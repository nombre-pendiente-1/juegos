<?php
namespace NextArc;
PHP_SAPI === 'cli' || exit;
define('DISABLE_WP_CRON',true);
$_SERVER['HTTP_HOST']='localhost:10038';
$_SERVER['REQUEST_URI']='/';
require 'wp-load.php';
global $wpdb;
if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'localhost') exit('Local only');
$code=create_room(0,0,['game'=>'sin-filtro']);
$table=table('rooms');
$room=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE code=%s",$code));
function call_api($action,$data=null,$cookie=[],$expected=200){
    global $code,$room;
    $headers=['Origin'=>home_url(),'X-Next-Arc'=>'1','Content-Type'=>'application/json'];
    $r=wp_remote_request(rest_url(API.'/rooms/'.$code.'/'.$action),['headers'=>$headers,
        'method'=>$data===null?'GET':'POST','body'=>$data===null?null:wp_json_encode($data),'cookies'=>$cookie]);
    if(is_wp_error($r))throw new \Exception($r->get_error_message());
    $status=wp_remote_retrieve_response_code($r);
    $s=wp_remote_retrieve_body($r);
    if($status!==$expected || !str_contains(wp_remote_retrieve_header($r,'cache-control'),'no-store'))
        throw new \Exception("$action $status ".substr($s,0,200));
    return $action==='join'?wp_remote_retrieve_cookies($r):json_decode($s,true);
}
function concurrent_sf(string $action, array $sessions, array $data): void {
    global $code;
    $multi = curl_multi_init();
    $requests = [];
    foreach ($sessions as $i => $session) {
        $h = curl_init(rest_url(API.'/rooms/'.$code.'/'.$action));
        curl_setopt_array($h, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => wp_json_encode($data[$i]), CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Origin: '.home_url(), 'Content-Type: application/json', 'X-Next-Arc: 1'],
            CURLOPT_COOKIE => $session[0]->name.'='.$session[0]->value,
        ]);
        curl_multi_add_handle($multi, $h);
        $requests[] = $h;
    }
    do {
        curl_multi_exec($multi, $active);
        if ($active) curl_multi_select($multi, 0.2);
    } while ($active);
    foreach ($requests as $h) {
        if (curl_getinfo($h, CURLINFO_RESPONSE_CODE) !== 200) {
            throw new \Exception($action . ' ' . curl_multi_getcontent($h));
        }
        curl_multi_remove_handle($multi, $h);
    }
}
try {
    call_api('start', [], [], 403);
    call_api('state?role=tv', null, [], 403);
    for ($i = 0; $i < 20; $i++) {
        $sessions[] = call_api('join', ['alias'=>'Demo '.$i]);
    }
    call_api('join', ['alias'=>'Otro'], [], 409);
    $people = players($room->id);
    command('start', $room, null, $people, 0, ['state'=>'lobby','run_no'=>1,'round_id'=>0], (int)(microtime(true)*1000));
    save_room($room);
    call_api('state?role=tv', null, $sessions[0], 403);
    $playerState = fn() => call_api('state?role=player', null, $sessions[0]);
    $base = ['run_no'=>1, 'round_id'=>$playerState()['round_id']];
    call_api('answer', $base + ['text'=>'<script>alert(1)</script>'], $sessions[0], 400);
    $responses = array_fill(0,20,$base + ['text'=>'Misma respuesta']);
    concurrent_sf('answer', $sessions, $responses);
    $s = $playerState();
    if ($s['state'] !== 'voting' || count($s['entries']) !== 20 || str_contains(json_encode($s['entries']),'Demo ') || isset($s['tv'])) {
        throw new \Exception('Anonymous answers');
    }
    foreach ($sessions as $session) {
        $player = call_api('state?role=player', null, $session);
        $keys[] = array_values(array_filter($player['entries'], fn($e) => $e['own']))[0]['key'];
    }
    call_api('vote', $base + ['option_id'=>$keys[0]], $sessions[0], 403);
    foreach ($sessions as $i=>$session) {
        $ballots[] = $base + ['option_id'=>$keys[($i+1)%20]];
    }
    $sessions[] = $sessions[0];
    $ballots[] = $ballots[0];
    concurrent_sf('vote', $sessions, $ballots);
    call_api('vote', $base + ['option_id'=>$keys[2]], $sessions[0], 409);
    $s = $playerState();
    if ($s['state'] !== 'results' || array_sum(array_column($s['ranking'],'points')) !== 2000 ||
        count(array_filter(array_column($s['entries'],'winner'))) !== 20) throw new \Exception('Tally');
    // Move only the synthetic round's deadline to exercise both clock boundaries.
    $room = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE code=%s", $code));
    command('next', $room, rounds($room)[0], $people, 0, $base + ['state'=>'results'], (int)(microtime(true)*1000));
    save_room($room);
    $base['round_id'] = $playerState()['round_id'];
    foreach ([0, 1] as $i) {
        call_api('answer', $base + ['text'=>'Late test '.$i], $sessions[$i]);
    }
    $wpdb->update(table('rounds'), ['deadline'=>time()*1000-1], ['id'=>$base['round_id']]);
    $s = $playerState();
    if ($s['state'] !== 'voting' || count($s['entries']) !== 2) throw new \Exception('Projected voting');
    call_api('answer', $base + ['text'=>'Too late'], $sessions[2], 409);
    call_api('vote', $base + ['option_id'=>$s['entries'][0]['key']], $sessions[2]);
    $wpdb->update(table('rounds'), ['deadline'=>time()*1000-1], ['id'=>$base['round_id']]);
    call_api('vote', $base + ['option_id'=>$s['entries'][1]['key']], $sessions[3], 409);
    $s = $playerState();
    if ($s['state'] !== 'results' || array_sum(array_column($s['ranking'],'points')) !== 2100) {
        throw new \Exception('Late vote or timeout');
    }
    echo "OK HTTP: deadlines, 20 players, 21st rejected, 20 simultaneous answers, 21 votes, 2000 points\n";
} finally {
    $wpdb->update($table,['expires_at'=>1],['id'=>$room->id,'host_user_id'=>0]);
    purge_expired_room((int) $room->id);
}

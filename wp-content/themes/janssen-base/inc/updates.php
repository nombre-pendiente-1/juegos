<?php
/** Private GitHub releases integrated with the native theme updater. */
declare(strict_types=1);

namespace Janssen\Base\Updates;

defined('ABSPATH') || exit;

const REPOSITORY = 'christianjc98/janssen-base';
const UPDATE_URI = 'https://github.com/' . REPOSITORY;
const API_ROOT = 'https://api.github.com/repos/' . REPOSITORY;

/** Credentials belong in server configuration, never theme files or URLs. */
function token(): string
{
    $value = defined('JANSSEN_BASE_GITHUB_TOKEN')
        ? constant('JANSSEN_BASE_GITHUB_TOKEN')
        : getenv('JANSSEN_BASE_GITHUB_TOKEN');
    return is_string($value) && !preg_match('/[\r\n]/', $value) ? trim($value) : '';
}

function cache_key(): string
{
    return 'janssen_base_release_v1_' . substr(hash('sha256', token()), 0, 16);
}

/** Only this repository's release-asset API can receive the credential. */
function is_asset_url(string $url): bool
{
    return (bool) preg_match('~^' . preg_quote(API_ROOT, '~') . '/releases/assets/[1-9][0-9]*$~D', $url);
}

/** Fetch an asset, stripping credentials before following GitHub's signed URL. */
function request_asset(string $url, array $options = [])
{
    if (!is_asset_url($url) || token() === '') {
        return new \WP_Error('janssen_base_asset', __('Private release access is not configured.', 'janssen-base'));
    }
    $args = array_merge($options, [
        'timeout' => 45,
        'redirection' => 0,
        'headers' => [
            'Authorization' => 'Bearer ' . token(),
            'Accept' => 'application/octet-stream',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'Janssen-Base-Updates',
        ],
    ]);
    $response = wp_safe_remote_get($url, $args);
    if (is_wp_error($response)) {
        return $response;
    }
    $code = wp_remote_retrieve_response_code($response);
    if (in_array($code, [301, 302, 303, 307, 308], true)) {
        $location = (string) wp_remote_retrieve_header($response, 'location');
        $parts = wp_parse_url($location);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || !in_array($parts['host'] ?? '', ['release-assets.githubusercontent.com', 'objects.githubusercontent.com'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return new \WP_Error('janssen_base_redirect', __('The release download redirect was rejected.', 'janssen-base'));
        }
        // The signed storage URL authorizes this request; never forward the token.
        $args['headers'] = ['Accept' => 'application/octet-stream', 'User-Agent' => 'Janssen-Base-Updates'];
        $response = wp_safe_remote_get($location, $args);
    }
    if (is_wp_error($response)) {
        return $response;
    }
    if (wp_remote_retrieve_response_code($response) !== 200) {
        return new \WP_Error('janssen_base_http', __('The private release could not be downloaded. Check repository access and token permissions.', 'janssen-base'));
    }
    return $response;
}

/** Resolve one stable release and its matching, size-bounded manifest. */
function fetch_release()
{
    if (token() === '') {
        return false;
    }
    $response = wp_safe_remote_get(API_ROOT . '/releases/latest', [
        'timeout' => 10,
        'redirection' => 0,
        'limit_response_size' => 262144,
        'headers' => [
            'Authorization' => 'Bearer ' . token(),
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'Janssen-Base-Updates',
        ],
    ]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return false;
    }
    $release = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($release) || ($release['draft'] ?? true) !== false
        || ($release['prerelease'] ?? true) !== false
        || !is_string($release['tag_name'] ?? null)
        || !preg_match('/^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/D', $release['tag_name'])
        || !is_array($release['assets'] ?? null)) {
        return false;
    }
    $assets = [];
    foreach ($release['assets'] as $asset) {
        if (is_array($asset) && ($asset['state'] ?? '') === 'uploaded'
            && in_array($asset['name'] ?? '', ['janssen-base.zip', 'janssen-base.json'], true)
            && is_string($asset['url'] ?? null) && is_asset_url($asset['url'])) {
            if (isset($assets[$asset['name']])) {
                return false;
            }
            $assets[$asset['name']] = $asset;
        }
    }
    if (!isset($assets['janssen-base.zip'], $assets['janssen-base.json'])) {
        return false;
    }
    $response = request_asset($assets['janssen-base.json']['url'], ['limit_response_size' => 65536]);
    if (is_wp_error($response)) {
        return false;
    }
    $manifest = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($manifest) || ($manifest['schema'] ?? null) !== 1
        || ($manifest['slug'] ?? '') !== 'janssen-base'
        || ($manifest['preview'] ?? false) !== false
        || ($manifest['asset'] ?? '') !== 'janssen-base.zip'
        || !is_string($manifest['version'] ?? null)
        || 'v' . $manifest['version'] !== $release['tag_name']
        || !is_string($manifest['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $manifest['sha256'])
        || !is_string($manifest['source_commit'] ?? null) || !preg_match('/^[a-f0-9]{40}$/D', $manifest['source_commit'])
        || !is_string($manifest['requires_wp'] ?? null) || !preg_match('/^[0-9]+\.[0-9]+(?:\.[0-9]+)?$/D', $manifest['requires_wp'])
        || !is_string($manifest['requires_php'] ?? null) || !preg_match('/^[0-9]+\.[0-9]+(?:\.[0-9]+)?$/D', $manifest['requires_php'])) {
        return false;
    }
    return [
        'version' => $manifest['version'],
        'requires' => $manifest['requires_wp'],
        'requires_php' => $manifest['requires_php'],
        'sha256' => $manifest['sha256'],
        'package' => $assets['janssen-base.zip']['url'],
        'url' => UPDATE_URI . '/releases/tag/' . $release['tag_name'],
    ];
}

/** Cache successful checks for an hour and failures briefly, per credential. */
function latest_release()
{
    if (token() === '') {
        return false;
    }
    $cached = get_site_transient(cache_key());
    if (is_array($cached) && array_key_exists('release', $cached)) {
        return $cached['release'];
    }
    $release = fetch_release();
    set_site_transient(cache_key(), ['release' => $release], $release ? 3600 : 300);
    return $release;
}

function clear_release_cache(): void
{
    delete_site_transient(cache_key());
}
add_action('delete_site_transient_update_themes', __NAMESPACE__ . '\\clear_release_cache');

/** WordPress decides update availability and preserves each site's opt-in. */
function theme_update($update, array $theme_data, string $stylesheet, array $locales)
{
    if ($stylesheet !== 'janssen-base' || ($theme_data['UpdateURI'] ?? '') !== UPDATE_URI || $update) {
        return $update;
    }
    $release = latest_release();
    if (!$release || version_compare($release['version'], (string) ($theme_data['Version'] ?? ''), '<')) {
        return false;
    }
    return [
        'theme' => 'janssen-base',
        'version' => $release['version'],
        'url' => $release['url'],
        'package' => $release['package'],
        'requires' => $release['requires'],
        'requires_php' => $release['requires_php'],
    ];
}
add_filter('update_themes_github.com', __NAMESPACE__ . '\\theme_update', 10, 4);

/** Download only our advertised package, verify it, then let core install it. */
function download_package($reply, string $package, $upgrader, array $hook_extra)
{
    if ($reply !== false || ($hook_extra['theme'] ?? '') !== 'janssen-base'
        || ($hook_extra['type'] ?? '') !== 'theme') {
        return $reply;
    }
    $release = latest_release();
    if (!$release || $package !== $release['package']) {
        return new \WP_Error('janssen_base_package', __('Release information changed or access is unavailable. Check for updates again.', 'janssen-base'));
    }
    $file = wp_tempnam('janssen-base.zip');
    if (!$file) {
        return new \WP_Error('janssen_base_temp', __('A temporary theme package could not be created.', 'janssen-base'));
    }
    $response = request_asset($package, [
        'stream' => true,
        'filename' => $file,
        'limit_response_size' => 52428800,
    ]);
    if (is_wp_error($response)) {
        wp_delete_file($file);
        return $response;
    }
    if (!hash_equals($release['sha256'], (string) hash_file('sha256', $file))) {
        wp_delete_file($file);
        return new \WP_Error('janssen_base_checksum', __('Theme package verification failed. Nothing was installed.', 'janssen-base'));
    }
    return $file;
}
add_filter('upgrader_pre_download', __NAMESPACE__ . '\\download_package', 10, 4);

function release_access_notice(): void
{
    if (!current_user_can('update_themes')) {
        return;
    }
    $screen = get_current_screen();
    if (!$screen || !in_array($screen->id, ['themes', 'themes-network', 'update-core', 'update-core-network'], true)) {
        return;
    }
    if (token() === '') {
        echo '<div class="notice notice-info"><p>' . esc_html__(
            'Janssen Base uses private GitHub releases. Configure JANSSEN_BASE_GITHUB_TOKEN in the server environment or wp-config.php with read-only Contents access to its repository to receive updates.',
            'janssen-base'
        ) . '</p></div>';
    } else {
        $cached = get_site_transient(cache_key());
        if (is_array($cached) && array_key_exists('release', $cached) && $cached['release'] === false) {
            echo '<div class="notice notice-warning"><p>' . esc_html__(
                'Janssen Base could not check its private release. Check the GitHub token, repository access and network connection, and confirm a stable release with its ZIP and manifest is published. Then check for updates again.',
                'janssen-base'
            ) . '</p></div>';
        }
    }
}
add_action('admin_notices', __NAMESPACE__ . '\\release_access_notice');

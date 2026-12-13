( function () {
	'use strict';

	const instances = new WeakMap();
	const tolerance = 2;

	/**
	 * Enhance an explicitly marked track; content and styling belong to its caller.
	 *
	 * @param {HTMLElement} root Carousel container.
	 */
	function init( root ) {
		if ( instances.has( root ) ) {
			return instances.get( root );
		}

		const track = root.querySelector( '[data-jb-carousel-track]' );
		const items = track
			? Array.from( track.children ).filter( ( item ) =>
					item.hasAttribute( 'data-jb-carousel-item' )
			  )
			: [];
		if ( ! track || ! items.length ) {
			return null;
		}

		const previous = root.querySelector( '[data-jb-carousel-previous]' );
		const next = root.querySelector( '[data-jb-carousel-next]' );
		const count = root.querySelector( '[data-jb-carousel-count]' );
		const status = root.querySelector( '[data-jb-carousel-status]' );
		const controls = root.querySelector( '[data-jb-carousel-controls]' );
		const motion = window.matchMedia( '(prefers-reduced-motion: reduce)' );
		let announcement;
		let frame;

		function geometry() {
			const style = window.getComputedStyle( track );
			const rtl = style.direction === 'rtl';
			const rect = track.getBoundingClientRect();
			const padding = parseFloat( style.scrollPaddingInlineStart ) || 0;
			const start = rtl
				? rect.right -
				  ( parseFloat( style.borderRightWidth ) || 0 ) -
				  padding
				: rect.left + track.clientLeft + padding;
			const max = Math.max( 0, track.scrollWidth - track.clientWidth );
			const offset = Math.max(
				0,
				Math.min( max, rtl ? -track.scrollLeft : track.scrollLeft )
			);
			const bounds = items.map( ( item ) => {
				const box = item.getBoundingClientRect();
				return {
					start: rtl ? start - box.right : box.left - start,
					end: rtl ? start - box.left : box.right - start,
				};
			} );
			const first = bounds.findIndex( ( box ) => box.end > tolerance );
			const min = Math.max(
				0,
				Math.min( max, offset + bounds[ 0 ].start )
			);
			return {
				rtl,
				min,
				max,
				offset,
				bounds,
				first: Math.max( 0, first ),
			};
		}

		function update() {
			const { min, max, offset, first } = geometry();
			if ( previous ) {
				previous.disabled = offset <= min + tolerance;
			}
			if ( next ) {
				next.disabled = offset >= max - tolerance;
			}
			if ( controls ) {
				controls.hidden = max - min <= tolerance;
			}
			const text = `${ first + 1 } / ${ items.length }`;
			if ( count ) {
				count.textContent = text;
			}
			window.clearTimeout( announcement );
			announcement = window.setTimeout( () => {
				if ( status && status.textContent !== text ) {
					status.textContent = text;
				}
			}, 180 );
		}

		function move( direction ) {
			const { rtl, min, max, offset, bounds } = geometry();
			const positions = bounds.map( ( box ) =>
				Math.max( min, Math.min( max, offset + box.start ) )
			);
			let target;
			if ( direction === 'start' ) {
				target = min;
			} else if ( direction === 'end' ) {
				target = max;
			} else if ( direction > 0 ) {
				target =
					positions.find(
						( position ) => position > offset + tolerance
					) ?? max;
			} else {
				target =
					positions
						.reverse()
						.find(
							( position ) => position < offset - tolerance
						) ?? min;
			}
			track.scrollTo( {
				left: rtl ? -target : target,
				behavior: motion.matches ? 'instant' : 'smooth',
			} );
		}

		previous?.addEventListener( 'click', () => move( -1 ) );
		next?.addEventListener( 'click', () => move( 1 ) );
		track.addEventListener( 'keydown', ( event ) => {
			// Links, native lightbox controls and editable descendants keep their keys.
			if (
				event.target !== track ||
				event.defaultPrevented ||
				event.altKey ||
				event.ctrlKey ||
				event.metaKey ||
				event.shiftKey
			) {
				return;
			}
			const rtl = window.getComputedStyle( track ).direction === 'rtl';
			const directions = {
				ArrowLeft: rtl ? 1 : -1,
				ArrowRight: rtl ? -1 : 1,
				Home: 'start',
				End: 'end',
			};
			if ( Object.hasOwn( directions, event.key ) ) {
				event.preventDefault();
				move( directions[ event.key ] );
			}
		} );
		track.addEventListener(
			'scroll',
			() => {
				window.cancelAnimationFrame( frame );
				frame = window.requestAnimationFrame( update );
			},
			{ passive: true }
		);
		track.addEventListener( 'load', update, true );
		if ( 'ResizeObserver' in window ) {
			const observer = new window.ResizeObserver( update );
			[ track, ...items ].forEach( ( element ) =>
				observer.observe( element )
			);
		} else {
			window.addEventListener( 'resize', update );
		}
		const instance = { update };
		instances.set( root, instance );
		update();
		return instance;
	}

	function initAll( scope = document ) {
		scope.querySelectorAll( '[data-jb-carousel]' ).forEach( init );
	}

	window.JanssenBaseCarousel = { init, initAll };
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => initAll(), {
			once: true,
		} );
	} else {
		initAll();
	}
} )();

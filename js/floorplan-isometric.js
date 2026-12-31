/**
 * CenterShop Grundplan – isometrisk projektion i browseren.
 *
 * Samme matematik som CenterShop_FloorPlan_Isometric i PHP, så admin-forhåndsvisningen
 * kan følge redigeringen uden et ekstra serverkald.
 */
( function ( window ) {
	'use strict';

	var COS30 = 0.86602540378;
	var SIN30 = 0.5;
	var WALL_HEIGHT = 52;
	var VIEW_PAD = 28;
	var FLOOR_WALL = 18;

	/**
	 * @param {number} value
	 * @return {string}
	 */
	function fmt( value ) {
		return ( Math.round( value * 10 ) / 10 ).toFixed( 1 );
	}

	/**
	 * @param {number} x
	 * @param {number} y
	 * @return {{x: number, y: number}}
	 */
	function project( x, y ) {
		return {
			x: ( x - y ) * COS30,
			y: ( x + y ) * SIN30
		};
	}

	/**
	 * @param {string} points
	 * @param {number} width
	 * @param {number} height
	 * @return {Array<{x: number, y: number}>}
	 */
	function pixelPoints( points, width, height ) {
		if ( ! points ) {
			return [];
		}
		return String( points ).trim().split( /\s+/ ).map( function ( pair ) {
			var xy = pair.split( ',' );
			return {
				x: parseFloat( xy[ 0 ] ) * width,
				y: parseFloat( xy[ 1 ] ) * height
			};
		} ).filter( function ( point ) {
			return ! isNaN( point.x ) && ! isNaN( point.y );
		} );
	}

	/**
	 * @param {Array<{x: number, y: number}>} points
	 * @return {number}
	 */
	function signedArea( points ) {
		var area = 0;
		var i;
		for ( i = 0; i < points.length; i++ ) {
			var a = points[ i ];
			var b = points[ ( i + 1 ) % points.length ];
			area += ( a.x * b.y ) - ( b.x * a.y );
		}
		return area / 2;
	}

	/**
	 * @param {{x: number, y: number}} a
	 * @param {{x: number, y: number}} b
	 * @param {number} winding
	 * @return {boolean}
	 */
	function wallFacesCamera( a, b, winding ) {
		var dx = b.x - a.x;
		var dy = b.y - a.y;
		var nx;
		var ny;
		if ( winding >= 0 ) {
			nx = dy;
			ny = -dx;
		} else {
			nx = -dy;
			ny = dx;
		}
		return ( nx + ny ) > 0.01;
	}

	/**
	 * @param {{x: number, y: number}} a
	 * @param {{x: number, y: number}} b
	 * @return {string}
	 */
	function wallShade( a, b ) {
		return Math.abs( b.x - a.x ) >= Math.abs( b.y - a.y ) ? 'left' : 'right';
	}

	/**
	 * @param {{min_x: number, min_y: number, max_x: number, max_y: number}|null} bounds
	 * @param {{x: number, y: number}} point
	 * @return {{min_x: number, min_y: number, max_x: number, max_y: number}}
	 */
	function expandBounds( bounds, point ) {
		if ( ! bounds ) {
			return {
				min_x: point.x,
				min_y: point.y,
				max_x: point.x,
				max_y: point.y
			};
		}
		return {
			min_x: Math.min( bounds.min_x, point.x ),
			min_y: Math.min( bounds.min_y, point.y ),
			max_x: Math.max( bounds.max_x, point.x ),
			max_y: Math.max( bounds.max_y, point.y )
		};
	}

	/**
	 * @param {Array<{x: number, y: number}>} points
	 * @return {{min_x: number, min_y: number, max_x: number, max_y: number}}
	 */
	function pointBounds( points ) {
		var bounds = null;
		points.forEach( function ( point ) {
			bounds = expandBounds( bounds, point );
		} );
		return bounds || { min_x: 0, min_y: 0, max_x: 0, max_y: 0 };
	}

	/**
	 * @param {{min_x: number, min_y: number, max_x: number, max_y: number}} bounds
	 * @return {{min_x: number, min_y: number, max_x: number, max_y: number}}
	 */
	function screenBounds( bounds ) {
		var corners = [
			project( bounds.min_x, bounds.min_y ),
			project( bounds.max_x, bounds.min_y ),
			project( bounds.max_x, bounds.max_y ),
			project( bounds.min_x, bounds.max_y )
		];
		var screen = null;
		corners.forEach( function ( corner ) {
			screen = expandBounds( screen, corner );
			screen = expandBounds( screen, { x: corner.x, y: corner.y + WALL_HEIGHT } );
		} );
		return screen || { min_x: 0, min_y: 0, max_x: 0, max_y: 0 };
	}

	/**
	 * @param {Array<{x: number, y: number}>} points
	 * @return {{roof: Array, walls: Array, depth: number}}
	 */
	function extrudeUnit( points ) {
		var roof = [];
		var walls = [];
		var depth = -Infinity;
		var winding = signedArea( points );
		var i;

		points.forEach( function ( point ) {
			roof.push( project( point.x, point.y ) );
			depth = Math.max( depth, point.x + point.y );
		} );

		for ( i = 0; i < points.length; i++ ) {
			var a = points[ i ];
			var b = points[ ( i + 1 ) % points.length ];
			if ( ! wallFacesCamera( a, b, winding ) ) {
				continue;
			}
			var roofA = project( a.x, a.y );
			var roofB = project( b.x, b.y );
			walls.push( {
				shade: wallShade( a, b ),
				points: [
					roofA,
					roofB,
					{ x: roofB.x, y: roofB.y + WALL_HEIGHT },
					{ x: roofA.x, y: roofA.y + WALL_HEIGHT }
				]
			} );
		}

		return {
			roof: roof,
			walls: walls,
			depth: depth
		};
	}

	/**
	 * @param {Object} left
	 * @param {Object} right
	 * @return {boolean}
	 */
	function screenBoundsOverlap( left, right ) {
		var a = left.screen;
		var b = right.screen;
		if ( ! a || ! b ) {
			return true;
		}
		return a.min_x < b.max_x && a.max_x > b.min_x && a.min_y < b.max_y && a.max_y > b.min_y;
	}

	/**
	 * @param {Object} back
	 * @param {Object} front
	 * @return {boolean}
	 */
	function unitIsNorthOf( back, front ) {
		return back.bounds && front.bounds && back.bounds.max_y <= front.bounds.min_y + 1;
	}

	/**
	 * @param {Object} back
	 * @param {Object} front
	 * @return {boolean}
	 */
	function unitIsBehind( back, front ) {
		if ( ! back.bounds || ! front.bounds ) {
			return false;
		}
		return unitIsNorthOf( back, front ) || ( back.bounds.max_x <= front.bounds.min_x + 1 );
	}

	/**
	 * @param {Array<Object>} units
	 * @return {Array<Object>}
	 */
	function sortUnits( units ) {
		var count = units.length;
		var after = [];
		var indegree = [];
		var i;
		var j;

		for ( i = 0; i < count; i++ ) {
			after[ i ] = [];
			indegree[ i ] = 0;
		}

		for ( i = 0; i < count; i++ ) {
			for ( j = i + 1; j < count; j++ ) {
				if ( ! screenBoundsOverlap( units[ i ], units[ j ] ) ) {
					continue;
				}
				var iBehindJ = unitIsBehind( units[ i ], units[ j ] );
				var jBehindI = unitIsBehind( units[ j ], units[ i ] );
				if ( iBehindJ && jBehindI ) {
					var iNorth = unitIsNorthOf( units[ i ], units[ j ] );
					var jNorth = unitIsNorthOf( units[ j ], units[ i ] );
					if ( iNorth && ! jNorth ) {
						iBehindJ = true;
						jBehindI = false;
					} else if ( jNorth && ! iNorth ) {
						iBehindJ = false;
						jBehindI = true;
					} else {
						iBehindJ = false;
						jBehindI = false;
					}
				}
				if ( iBehindJ && ! jBehindI ) {
					after[ i ].push( j );
					indegree[ j ] += 1;
				} else if ( jBehindI && ! iBehindJ ) {
					after[ j ].push( i );
					indegree[ i ] += 1;
				} else if ( units[ i ].depth > units[ j ].depth ) {
					after[ j ].push( i );
					indegree[ i ] += 1;
				} else if ( units[ j ].depth > units[ i ].depth ) {
					after[ i ].push( j );
					indegree[ j ] += 1;
				}
			}
		}

		var ready = [];
		for ( i = 0; i < count; i++ ) {
			if ( 0 === indegree[ i ] ) {
				ready.push( i );
			}
		}

		var ordered = [];
		var seen = {};
		while ( ready.length ) {
			ready.sort( function ( left, right ) {
				var depth = units[ left ].depth - units[ right ].depth;
				return 0 !== depth ? depth : left - right;
			} );
			var current = ready.shift();
			ordered.push( units[ current ] );
			seen[ current ] = true;
			after[ current ].forEach( function ( next ) {
				indegree[ next ] -= 1;
				if ( 0 === indegree[ next ] ) {
					ready.push( next );
				}
			} );
		}

		if ( ordered.length !== count ) {
			var remaining = [];
			for ( i = 0; i < count; i++ ) {
				if ( ! seen[ i ] ) {
					remaining.push( units[ i ] );
				}
			}
			remaining.sort( function ( left, right ) {
				return left.depth - right.depth;
			} );
			ordered = ordered.concat( remaining );
		}

		return ordered;
	}

	/**
	 * @param {Array<Object>} units
	 * @param {Array<{x: number, y: number}>} floor
	 * @return {{min_x: number, min_y: number, width: number, height: number}}
	 */
	function sceneViewBox( units, floor ) {
		var bounds = null;
		floor.forEach( function ( point ) {
			var proj = project( point.x, point.y );
			bounds = expandBounds( bounds, proj );
			bounds = expandBounds( bounds, { x: proj.x, y: proj.y + FLOOR_WALL } );
		} );
		units.forEach( function ( unit ) {
			unit.roof.forEach( function ( point ) {
				bounds = expandBounds( bounds, point );
				bounds = expandBounds( bounds, { x: point.x, y: point.y + WALL_HEIGHT } );
			} );
		} );
		if ( ! bounds ) {
			return { min_x: 0, min_y: 0, width: 1, height: 1 };
		}
		return {
			min_x: bounds.min_x - VIEW_PAD,
			min_y: bounds.min_y - VIEW_PAD,
			width: Math.max( 1, ( bounds.max_x + VIEW_PAD ) - ( bounds.min_x - VIEW_PAD ) ),
			height: Math.max( 1, ( bounds.max_y + VIEW_PAD ) - ( bounds.min_y - VIEW_PAD ) )
		};
	}

	/**
	 * @param {Array<Object>} areas
	 * @param {number} width
	 * @param {number} height
	 * @return {{units: Array, floor: Array, view_box: Object}}
	 */
	function buildScene( areas, width, height ) {
		var units = [];
		var bounds = null;

		( areas || [] ).forEach( function ( area, index ) {
			var points = pixelPoints( area.points || '', width, height );
			if ( points.length < 3 ) {
				return;
			}
			var unit = extrudeUnit( points );
			unit.index = index;
			unit.source = area;
			unit.bounds = pointBounds( points );
			unit.screen = screenBounds( unit.bounds );
			units.push( unit );
			points.forEach( function ( point ) {
				bounds = expandBounds( bounds, point );
			} );
		} );

		units = sortUnits( units );

		var floor = [];
		if ( bounds ) {
			var padX = Math.max( 16, width * 0.02 );
			var padY = Math.max( 16, height * 0.03 );
			var frontX = padX + WALL_HEIGHT;
			var frontY = padY + WALL_HEIGHT;
			floor = [
				{ x: bounds.min_x - padX, y: bounds.min_y - padY },
				{ x: bounds.max_x + frontX, y: bounds.min_y - padY },
				{ x: bounds.max_x + frontX, y: bounds.max_y + frontY },
				{ x: bounds.min_x - padX, y: bounds.max_y + frontY }
			];
		}

		return {
			units: units,
			floor: floor,
			view_box: sceneViewBox( units, floor )
		};
	}

	/**
	 * @param {Array<{x: number, y: number}>} points
	 * @return {string}
	 */
	function pointsAttr( points ) {
		return points.map( function ( point ) {
			return fmt( point.x ) + ',' + fmt( point.y );
		} ).join( ' ' );
	}

	/**
	 * @param {Array<{x: number, y: number}>} floor
	 * @return {string}
	 */
	function renderFloor( floor ) {
		if ( floor.length < 3 ) {
			return '';
		}
		var roof = floor.map( function ( point ) {
			return project( point.x, point.y );
		} );
		var winding = signedArea( floor );
		var html = '<g class="floorplan-iso-floor" pointer-events="none">';
		var i;
		for ( i = 0; i < floor.length; i++ ) {
			var a = floor[ i ];
			var b = floor[ ( i + 1 ) % floor.length ];
			if ( ! wallFacesCamera( a, b, winding ) ) {
				continue;
			}
			var roofA = project( a.x, a.y );
			var roofB = project( b.x, b.y );
			var shade = wallShade( a, b );
			html += '<polygon class="floorplan-iso-floor-side floorplan-iso-floor-side--' + shade + '" points="' + pointsAttr( [
				roofA,
				roofB,
				{ x: roofB.x, y: roofB.y + FLOOR_WALL },
				{ x: roofA.x, y: roofA.y + FLOOR_WALL }
			] ) + '"></polygon>';
		}
		html += '<polygon class="floorplan-iso-floor-plate" points="' + pointsAttr( roof ) + '"></polygon></g>';
		return html;
	}

	/**
	 * @param {number} x
	 * @param {number} y
	 * @param {number} width
	 * @param {number} height
	 * @param {Object} viewBox
	 * @return {{x: number, y: number}}
	 */
	function markerPercentages( x, y, width, height, viewBox ) {
		var proj = project( x * width, y * height );
		var vw = viewBox.width > 0 ? viewBox.width : 1;
		var vh = viewBox.height > 0 ? viewBox.height : 1;
		return {
			x: ( ( proj.x - viewBox.min_x ) / vw ) * 100,
			y: ( ( proj.y - viewBox.min_y ) / vh ) * 100
		};
	}

	/**
	 * @param {Array<Object>} units
	 * @param {Array} floor
	 * @param {Object} viewBox
	 * @param {Object} [options]
	 * @return {string}
	 */
	function renderSvg( units, floor, viewBox, options ) {
		options = options || {};
		var view = fmt( viewBox.min_x ) + ' ' + fmt( viewBox.min_y ) + ' ' + fmt( viewBox.width ) + ' ' + fmt( viewBox.height );
		var html = '<svg class="' + ( options.className || 'floorplan-svg floorplan-svg--isometric' ) + '" xmlns="http://www.w3.org/2000/svg" viewBox="' + view + '" role="group"';
		if ( options.id ) {
			html += ' id="' + options.id + '"';
		}
		if ( options.hidden ) {
			html += ' hidden';
		}
		html += ' aria-label="' + ( options.label || '3D-grundplan' ) + '">';
		html += renderFloor( floor );
		units.forEach( function ( unit ) {
			html += '<g class="floorplan-iso-unit"' + ( 'number' === typeof unit.index ? ' data-index="' + unit.index + '"' : '' ) + '>';
			unit.walls.forEach( function ( wall ) {
				html += '<polygon class="floorplan-iso-wall floorplan-iso-wall--' + wall.shade + '" points="' + pointsAttr( wall.points ) + '" pointer-events="none"></polygon>';
			} );
			html += '<polygon class="floorplan-area' + ( unit.source && unit.source.shop_id ? ' has-shop' : '' ) + ( options.selected === unit.index ? ' is-selected' : '' ) + '" points="' + pointsAttr( unit.roof ) + '" data-index="' + unit.index + '"></polygon></g>';
		} );
		html += '</svg>';
		return html;
	}

	window.CenterShopFloorplanIsometric = {
		project: project,
		buildScene: buildScene,
		markerPercentages: markerPercentages,
		renderSvg: renderSvg
	};
}( window ) );

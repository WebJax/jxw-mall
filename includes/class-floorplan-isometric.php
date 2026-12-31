<?php
/**
 * Isometric projection of the 2D floorplan units.
 *
 * The 2D polygons stay the source of truth. This class only projects them
 * into an isometric SVG with roofs, camera-facing walls and depth sorting.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CenterShop_FloorPlan_Isometric {

	/**
	 * cos(30°) used by the prototype isometric matrix.
	 */
	const COS30 = 0.86602540378;

	/**
	 * sin(30°) used by the prototype isometric matrix.
	 */
	const SIN30 = 0.5;

	/**
	 * Wall height in isometric screen units.
	 */
	const WALL_HEIGHT = 52.0;

	/**
	 * Extra space around the projected map.
	 */
	const VIEW_PAD = 28.0;

	/**
	 * Project a 2D map point into isometric screen space.
	 *
	 * @param float $x Map X in pixels.
	 * @param float $y Map Y in pixels.
	 * @return array{x: float, y: float}
	 */
	public static function project( float $x, float $y ): array {
		return array(
			'x' => ( $x - $y ) * self::COS30,
			'y' => ( $x + $y ) * self::SIN30,
		);
	}

	/**
	 * Convert a normalized point string into pixel pairs.
	 *
	 * @param string $points Normalized "x,y x,y" string.
	 * @param int    $width  Map width.
	 * @param int    $height Map height.
	 * @return array<int, array{x: float, y: float}>
	 */
	public static function pixel_points( string $points, int $width, int $height ): array {
		$out = array();
		foreach ( preg_split( '/\s+/', trim( $points ) ) as $pair ) {
			$xy = explode( ',', $pair );
			if ( 2 !== count( $xy ) ) {
				continue;
			}
			$out[] = array(
				'x' => (float) $xy[0] * $width,
				'y' => (float) $xy[1] * $height,
			);
		}
		return $out;
	}

	/**
	 * Build extruded isometric units and a shared floor plate.
	 *
	 * @param array<int, array<string, mixed>> $areas  Saved floorplan areas.
	 * @param int                              $width  Map width.
	 * @param int                              $height Map height.
	 * @return array{units: array<int, array<string, mixed>>, floor: array<int, array{x: float, y: float}>, view_box: array{min_x: float, min_y: float, width: float, height: float}}
	 */
	public static function build_scene( array $areas, int $width, int $height ): array {
		$units  = array();
		$bounds = null;

		foreach ( $areas as $index => $area ) {
			$points = self::pixel_points( isset( $area['points'] ) ? (string) $area['points'] : '', $width, $height );
			if ( count( $points ) < 3 ) {
				continue;
			}

			$unit           = self::extrude_unit( $points );
			$unit['index']  = (int) $index;
			$unit['source'] = $area;
			$unit['bounds'] = self::point_bounds( $points );
			$unit['screen'] = self::screen_bounds( $unit['bounds'] );
			$units[]        = $unit;

			foreach ( $points as $point ) {
				$bounds = self::expand_bounds( $bounds, $point );
			}
		}

		$units = self::sort_units( $units );

		$floor = array();
		if ( is_array( $bounds ) ) {
			$pad_x = max( 16.0, $width * 0.02 );
			$pad_y = max( 16.0, $height * 0.03 );
			// Walls drop straight down, which equals +WALL_HEIGHT on both map axes.
			// The plate must reach that far forward, or the front bases hang off the edge.
			$front_x = $pad_x + self::WALL_HEIGHT;
			$front_y = $pad_y + self::WALL_HEIGHT;
			$floor   = array(
				array( 'x' => $bounds['min_x'] - $pad_x, 'y' => $bounds['min_y'] - $pad_y ),
				array( 'x' => $bounds['max_x'] + $front_x, 'y' => $bounds['min_y'] - $pad_y ),
				array( 'x' => $bounds['max_x'] + $front_x, 'y' => $bounds['max_y'] + $front_y ),
				array( 'x' => $bounds['min_x'] - $pad_x, 'y' => $bounds['max_y'] + $front_y ),
			);
		}

		return array(
			'units'    => $units,
			'floor'    => $floor,
			'view_box' => self::scene_view_box( $units, $floor ),
		);
	}

	/**
	 * Extrude one 2D polygon into roof and camera-facing walls.
	 *
	 * @param array<int, array{x: float, y: float}> $points Pixel points.
	 * @return array{roof: array<int, array{x: float, y: float}>, walls: array<int, array{points: array<int, array{x: float, y: float}>, shade: string}>, depth: float}
	 */
	public static function extrude_unit( array $points ): array {
		$roof    = array();
		$walls   = array();
		$depth   = -INF;
		$count   = count( $points );
		$winding = self::signed_area( $points );

		foreach ( $points as $point ) {
			$proj   = self::project( $point['x'], $point['y'] );
			$roof[] = $proj;
			$depth  = max( $depth, $point['x'] + $point['y'] );
		}

		for ( $i = 0; $i < $count; $i++ ) {
			$a = $points[ $i ];
			$b = $points[ ( $i + 1 ) % $count ];
			if ( ! self::wall_faces_camera( $a, $b, $winding ) ) {
				continue;
			}

			$roof_a = self::project( $a['x'], $a['y'] );
			$roof_b = self::project( $b['x'], $b['y'] );
			$shade  = self::wall_shade( $a, $b );

			$walls[] = array(
				'shade'  => $shade,
				'points' => array(
					$roof_a,
					$roof_b,
					array( 'x' => $roof_b['x'], 'y' => $roof_b['y'] + self::WALL_HEIGHT ),
					array( 'x' => $roof_a['x'], 'y' => $roof_a['y'] + self::WALL_HEIGHT ),
				),
			);
		}

		return array(
			'roof'  => $roof,
			'walls' => $walls,
			'depth' => $depth,
		);
	}

	/**
	 * Place a 2D marker on the isometric roof plane, as percentages of the viewBox.
	 *
	 * @param float                                                              $x        Normalized X.
	 * @param float                                                              $y        Normalized Y.
	 * @param int                                                                $width    Map width.
	 * @param int                                                                $height   Map height.
	 * @param array{min_x: float, min_y: float, width: float, height: float} $view_box Scene viewBox.
	 * @return array{x: float, y: float}
	 */
	public static function marker_percentages( float $x, float $y, int $width, int $height, array $view_box ): array {
		$proj = self::project( $x * $width, $y * $height );
		$vw   = $view_box['width'] > 0 ? $view_box['width'] : 1.0;
		$vh   = $view_box['height'] > 0 ? $view_box['height'] : 1.0;

		return array(
			'x' => ( ( $proj['x'] - $view_box['min_x'] ) / $vw ) * 100,
			'y' => ( ( $proj['y'] - $view_box['min_y'] ) / $vh ) * 100,
		);
	}

	/**
	 * Render the isometric SVG. Interactive roofs reuse the 2D area classes.
	 *
	 * @param array<int, array<string, mixed>>                                   $units      Prepared units with markup fields.
	 * @param array<int, array{x: float, y: float}>                              $floor      Floor plate points.
	 * @param array{min_x: float, min_y: float, width: float, height: float}     $view_box   Scene viewBox.
	 * @param array{hidden?: bool, id?: string, class?: string, label?: string} $args      Optional SVG attributes.
	 * @return string
	 */
	public static function render_svg( array $units, array $floor, array $view_box, array $args = array() ): string {
		$view = sprintf(
			'%s %s %s %s',
			self::fmt( $view_box['min_x'] ),
			self::fmt( $view_box['min_y'] ),
			self::fmt( $view_box['width'] ),
			self::fmt( $view_box['height'] )
		);

		$hidden = ! array_key_exists( 'hidden', $args ) || ! empty( $args['hidden'] );
		$class  = isset( $args['class'] ) ? (string) $args['class'] : 'floorplan-svg floorplan-svg--isometric';
		$label  = isset( $args['label'] ) ? (string) $args['label'] : __( '3D-grundplan', 'centershop_txtdomain' );
		$id     = isset( $args['id'] ) ? (string) $args['id'] : '';

		$html = '<svg class="' . esc_attr( $class ) . '" xmlns="http://www.w3.org/2000/svg" viewBox="' . esc_attr( $view ) . '" role="group" aria-label="' . esc_attr( $label ) . '"';
		if ( '' !== $id ) {
			$html .= ' id="' . esc_attr( $id ) . '"';
		}
		if ( $hidden ) {
			$html .= ' hidden';
		}
		$html .= '>';
		$html .= self::render_floor( $floor );

		foreach ( $units as $unit ) {
			$unit_attrs = '';
			if ( isset( $unit['index'] ) ) {
				$unit_attrs = ' data-index="' . esc_attr( (string) (int) $unit['index'] ) . '"';
			}
			$html .= '<g class="floorplan-iso-unit"' . $unit_attrs . '>';
			foreach ( $unit['walls'] as $wall ) {
				$html .= '<polygon class="floorplan-iso-wall floorplan-iso-wall--' . esc_attr( $wall['shade'] ) . '" points="' . esc_attr( self::points_attr( $wall['points'] ) ) . '" pointer-events="none"></polygon>';
			}

			$attrs = isset( $unit['attrs'] ) && is_array( $unit['attrs'] ) ? $unit['attrs'] : array();
			$html .= '<polygon class="' . esc_attr( (string) ( $unit['classes'] ?? 'floorplan-area-front' ) ) . '" points="' . esc_attr( self::points_attr( $unit['roof'] ) ) . '"';
			foreach ( $attrs as $name => $value ) {
				if ( '' === (string) $value ) {
					continue;
				}
				$html .= ' ' . esc_attr( (string) $name ) . '="' . esc_attr( (string) $value ) . '"';
			}
			$html .= '></polygon></g>';
		}

		$html .= '</svg>';
		return $html;
	}

	/**
	 * South-facing walls are lighter; east-facing walls are darker.
	 *
	 * Shade follows the edge in map space, so it stays correct for both
	 * clockwise and counter-clockwise polygons.
	 *
	 * @param array{x: float, y: float} $a Edge start.
	 * @param array{x: float, y: float} $b Edge end.
	 */
	private static function wall_shade( array $a, array $b ): string {
		return abs( $b['x'] - $a['x'] ) >= abs( $b['y'] - $a['y'] ) ? 'left' : 'right';
	}

	/**
	 * Draw back units first. A long unit can have a close south edge and still
	 * sit behind the shops along its east side, so max(x+y) is not enough.
	 *
	 * @param array<int, array<string, mixed>> $units Units with bounds and depth.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sort_units( array $units ): array {
		$count    = count( $units );
		$after    = array_fill( 0, $count, array() );
		$indegree = array_fill( 0, $count, 0 );

		for ( $i = 0; $i < $count; $i++ ) {
			for ( $j = $i + 1; $j < $count; $j++ ) {
				if ( ! self::screen_bounds_overlap( $units[ $i ], $units[ $j ] ) ) {
					continue;
				}

				$i_behind_j = self::unit_is_behind( $units[ $i ], $units[ $j ] );
				$j_behind_i = self::unit_is_behind( $units[ $j ], $units[ $i ] );

				if ( $i_behind_j && $j_behind_i ) {
					$i_north = self::unit_is_north_of( $units[ $i ], $units[ $j ] );
					$j_north = self::unit_is_north_of( $units[ $j ], $units[ $i ] );
					if ( $i_north && ! $j_north ) {
						$i_behind_j = true;
						$j_behind_i = false;
					} elseif ( $j_north && ! $i_north ) {
						$i_behind_j = false;
						$j_behind_i = true;
					} else {
						$i_behind_j = false;
						$j_behind_i = false;
					}
				}

				if ( $i_behind_j && ! $j_behind_i ) {
					$after[ $i ][] = $j;
					++$indegree[ $j ];
				} elseif ( $j_behind_i && ! $i_behind_j ) {
					$after[ $j ][] = $i;
					++$indegree[ $i ];
				} elseif ( $units[ $i ]['depth'] > $units[ $j ]['depth'] ) {
					$after[ $j ][] = $i;
					++$indegree[ $i ];
				} elseif ( $units[ $j ]['depth'] > $units[ $i ]['depth'] ) {
					$after[ $i ][] = $j;
					++$indegree[ $j ];
				}
			}
		}

		$ready = array();
		for ( $i = 0; $i < $count; $i++ ) {
			if ( 0 === $indegree[ $i ] ) {
				$ready[] = $i;
			}
		}

		$ordered = array();
		$seen    = array();
		while ( $ready ) {
			usort(
				$ready,
				static function ( int $left, int $right ) use ( $units ): int {
					$depth = $units[ $left ]['depth'] <=> $units[ $right ]['depth'];
					return 0 !== $depth ? $depth : ( $left <=> $right );
				}
			);
			$current           = array_shift( $ready );
			$ordered[]         = $units[ $current ];
			$seen[ $current ]  = true;
			foreach ( $after[ $current ] as $next ) {
				--$indegree[ $next ];
				if ( 0 === $indegree[ $next ] ) {
					$ready[] = $next;
				}
			}
		}

		if ( count( $ordered ) !== $count ) {
			$remaining = array();
			for ( $i = 0; $i < $count; $i++ ) {
				if ( empty( $seen[ $i ] ) ) {
					$remaining[] = $units[ $i ];
				}
			}
			usort(
				$remaining,
				static function ( array $left, array $right ): int {
					return $left['depth'] <=> $right['depth'];
				}
			);
			$ordered = array_merge( $ordered, $remaining );
		}

		return $ordered;
	}

	/**
	 * Whether $back sits fully north or west of $front.
	 *
	 * @param array<string, mixed> $back  Candidate back unit.
	 * @param array<string, mixed> $front Candidate front unit.
	 */
	private static function unit_is_behind( array $back, array $front ): bool {
		$back_box  = isset( $back['bounds'] ) && is_array( $back['bounds'] ) ? $back['bounds'] : array();
		$front_box = isset( $front['bounds'] ) && is_array( $front['bounds'] ) ? $front['bounds'] : array();
		if ( ! $back_box || ! $front_box ) {
			return false;
		}

		return self::unit_is_north_of( $back, $front )
			|| ( $back_box['max_x'] <= $front_box['min_x'] + 1.0 );
	}

	/**
	 * Whether $back sits fully north of $front.
	 *
	 * @param array<string, mixed> $back  Candidate back unit.
	 * @param array<string, mixed> $front Candidate front unit.
	 */
	private static function unit_is_north_of( array $back, array $front ): bool {
		$back_box  = isset( $back['bounds'] ) && is_array( $back['bounds'] ) ? $back['bounds'] : array();
		$front_box = isset( $front['bounds'] ) && is_array( $front['bounds'] ) ? $front['bounds'] : array();
		if ( ! $back_box || ! $front_box ) {
			return false;
		}

		return $back_box['max_y'] <= $front_box['min_y'] + 1.0;
	}

	/**
	 * Screen bounds of an extruded map box, including wall height.
	 *
	 * @param array{min_x: float, min_y: float, max_x: float, max_y: float} $bounds Map bounds.
	 * @return array{min_x: float, min_y: float, max_x: float, max_y: float}
	 */
	private static function screen_bounds( array $bounds ): array {
		$corners = array(
			self::project( $bounds['min_x'], $bounds['min_y'] ),
			self::project( $bounds['max_x'], $bounds['min_y'] ),
			self::project( $bounds['max_x'], $bounds['max_y'] ),
			self::project( $bounds['min_x'], $bounds['max_y'] ),
		);
		$screen  = null;
		foreach ( $corners as $corner ) {
			$screen = self::expand_bounds( $screen, $corner );
			$screen = self::expand_bounds(
				$screen,
				array(
					'x' => $corner['x'],
					'y' => $corner['y'] + self::WALL_HEIGHT,
				)
			);
		}

		return is_array( $screen ) ? $screen : array(
			'min_x' => 0.0,
			'min_y' => 0.0,
			'max_x' => 0.0,
			'max_y' => 0.0,
		);
	}

	/**
	 * Whether two units can cover each other in the isometric view.
	 *
	 * @param array<string, mixed> $left  First unit.
	 * @param array<string, mixed> $right Second unit.
	 */
	private static function screen_bounds_overlap( array $left, array $right ): bool {
		$a = isset( $left['screen'] ) && is_array( $left['screen'] ) ? $left['screen'] : array();
		$b = isset( $right['screen'] ) && is_array( $right['screen'] ) ? $right['screen'] : array();
		if ( ! $a || ! $b ) {
			return true;
		}

		return $a['min_x'] < $b['max_x']
			&& $a['max_x'] > $b['min_x']
			&& $a['min_y'] < $b['max_y']
			&& $a['max_y'] > $b['min_y'];
	}

	/**
	 * Axis-aligned bounds of a pixel polygon.
	 *
	 * @param array<int, array{x: float, y: float}> $points Pixel points.
	 * @return array{min_x: float, min_y: float, max_x: float, max_y: float}
	 */
	private static function point_bounds( array $points ): array {
		$bounds = null;
		foreach ( $points as $point ) {
			$bounds = self::expand_bounds( $bounds, $point );
		}

		return is_array( $bounds ) ? $bounds : array(
			'min_x' => 0.0,
			'min_y' => 0.0,
			'max_x' => 0.0,
			'max_y' => 0.0,
		);
	}

	/**
	 * Whether a wall should be drawn for the current camera.
	 *
	 * @param array{x: float, y: float} $a       Edge start.
	 * @param array{x: float, y: float} $b       Edge end.
	 * @param float                     $winding Signed polygon area.
	 */
	private static function wall_faces_camera( array $a, array $b, float $winding ): bool {
		$dx = $b['x'] - $a['x'];
		$dy = $b['y'] - $a['y'];

		// Positive shoelace is clockwise when Y grows downward.
		if ( $winding >= 0 ) {
			$nx = $dy;
			$ny = -$dx;
		} else {
			$nx = -$dy;
			$ny = $dx;
		}

		return ( $nx + $ny ) > 0.01;
	}

	/**
	 * Signed area of a polygon. Positive means clockwise in screen space.
	 *
	 * @param array<int, array{x: float, y: float}> $points Polygon points.
	 */
	private static function signed_area( array $points ): float {
		$area  = 0.0;
		$count = count( $points );
		for ( $i = 0; $i < $count; $i++ ) {
			$a     = $points[ $i ];
			$b     = $points[ ( $i + 1 ) % $count ];
			$area += ( $a['x'] * $b['y'] ) - ( $b['x'] * $a['y'] );
		}
		return $area / 2;
	}

	/**
	 * Draw the shared floor plate and its front walls.
	 *
	 * @param array<int, array{x: float, y: float}> $floor Floor corners in map pixels.
	 */
	private static function render_floor( array $floor ): string {
		if ( count( $floor ) < 3 ) {
			return '';
		}

		$roof    = array();
		$winding = self::signed_area( $floor );
		foreach ( $floor as $point ) {
			$roof[] = self::project( $point['x'], $point['y'] );
		}

		$html  = '<g class="floorplan-iso-floor" pointer-events="none">';
		$count = count( $floor );
		for ( $i = 0; $i < $count; $i++ ) {
			$a = $floor[ $i ];
			$b = $floor[ ( $i + 1 ) % $count ];
			if ( ! self::wall_faces_camera( $a, $b, $winding ) ) {
				continue;
			}
			$roof_a = self::project( $a['x'], $a['y'] );
			$roof_b = self::project( $b['x'], $b['y'] );
			$shade  = self::wall_shade( $a, $b );
			$wall   = array(
				$roof_a,
				$roof_b,
				array( 'x' => $roof_b['x'], 'y' => $roof_b['y'] + 18 ),
				array( 'x' => $roof_a['x'], 'y' => $roof_a['y'] + 18 ),
			);
			$html  .= '<polygon class="floorplan-iso-floor-side floorplan-iso-floor-side--' . esc_attr( $shade ) . '" points="' . esc_attr( self::points_attr( $wall ) ) . '"></polygon>';
		}

		$html .= '<polygon class="floorplan-iso-floor-plate" points="' . esc_attr( self::points_attr( $roof ) ) . '"></polygon></g>';
		return $html;
	}

	/**
	 * Compute a padded viewBox that includes roofs, walls and the floor plate.
	 *
	 * @param array<int, array<string, mixed>>      $units Units.
	 * @param array<int, array{x: float, y: float}> $floor Floor corners.
	 * @return array{min_x: float, min_y: float, width: float, height: float}
	 */
	private static function scene_view_box( array $units, array $floor ): array {
		$bounds = null;

		foreach ( $floor as $point ) {
			$proj   = self::project( $point['x'], $point['y'] );
			$bounds = self::expand_bounds( $bounds, $proj );
			$bounds = self::expand_bounds( $bounds, array( 'x' => $proj['x'], 'y' => $proj['y'] + 18 ) );
		}

		foreach ( $units as $unit ) {
			foreach ( $unit['roof'] as $point ) {
				$bounds = self::expand_bounds( $bounds, $point );
				$bounds = self::expand_bounds( $bounds, array( 'x' => $point['x'], 'y' => $point['y'] + self::WALL_HEIGHT ) );
			}
		}

		if ( ! is_array( $bounds ) ) {
			return array(
				'min_x'  => 0.0,
				'min_y'  => 0.0,
				'width'  => 1.0,
				'height' => 1.0,
			);
		}

		$min_x = $bounds['min_x'] - self::VIEW_PAD;
		$min_y = $bounds['min_y'] - self::VIEW_PAD;
		$max_x = $bounds['max_x'] + self::VIEW_PAD;
		$max_y = $bounds['max_y'] + self::VIEW_PAD;

		return array(
			'min_x'  => $min_x,
			'min_y'  => $min_y,
			'width'  => max( 1.0, $max_x - $min_x ),
			'height' => max( 1.0, $max_y - $min_y ),
		);
	}

	/**
	 * Expand an axis-aligned bounds box.
	 *
	 * @param array{min_x: float, min_y: float, max_x: float, max_y: float}|null $bounds Current bounds.
	 * @param array{x: float, y: float}                                          $point  Point to include.
	 * @return array{min_x: float, min_y: float, max_x: float, max_y: float}
	 */
	private static function expand_bounds( ?array $bounds, array $point ): array {
		if ( null === $bounds ) {
			return array(
				'min_x' => $point['x'],
				'min_y' => $point['y'],
				'max_x' => $point['x'],
				'max_y' => $point['y'],
			);
		}

		$bounds['min_x'] = min( $bounds['min_x'], $point['x'] );
		$bounds['min_y'] = min( $bounds['min_y'], $point['y'] );
		$bounds['max_x'] = max( $bounds['max_x'], $point['x'] );
		$bounds['max_y'] = max( $bounds['max_y'], $point['y'] );
		return $bounds;
	}

	/**
	 * Format projected points for an SVG points attribute.
	 *
	 * @param array<int, array{x: float, y: float}> $points Points.
	 */
	private static function points_attr( array $points ): string {
		$out = array();
		foreach ( $points as $point ) {
			$out[] = self::fmt( $point['x'] ) . ',' . self::fmt( $point['y'] );
		}
		return implode( ' ', $out );
	}

	/**
	 * Format a coordinate with one decimal.
	 *
	 * @param float $value Coordinate.
	 */
	private static function fmt( float $value ): string {
		return number_format( $value, 1, '.', '' );
	}
}

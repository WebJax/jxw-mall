<?php
/**
 * Opening Hours v2 – structured JSON storage with Schema.org output
 *
 * Meta keys:
 *   butik_aabentider_v2      – JSON (see schema below)
 *   butik_aabentider_migrated – '1' when auto-migration has run
 *
 * JSON schema:
 * {
 *   "days": {
 *     "mandag":  { "inherit": bool, "status": "open|closed", "from": "HH:MM", "to": "HH:MM" },
 *     ...
 *   },
 *   "follow_center_special": bool,
 *   "exceptions": [
 *     { "from_date": "YYYY-MM-DD", "to_date": "YYYY-MM-DD", "status": "open|closed", "label": "...", "from": "HH:MM", "to": "HH:MM" }
 *   ]
 * }
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

define( 'JXW_OH_DAYS', [
    'mandag'  => 'Mandag',
    'tirsdag' => 'Tirsdag',
    'onsdag'  => 'Onsdag',
    'torsdag' => 'Torsdag',
    'fredag'  => 'Fredag',
    'lordag'  => 'Lørdag',
    'sondag'  => 'Søndag',
] );

define( 'JXW_OH_SCHEMA_DAY_MAP', [
    'mandag'  => 'Monday',
    'tirsdag' => 'Tuesday',
    'onsdag'  => 'Wednesday',
    'torsdag' => 'Thursday',
    'fredag'  => 'Friday',
    'lordag'  => 'Saturday',
    'sondag'  => 'Sunday',
] );

// ---------------------------------------------------------------------------
// Data access
// ---------------------------------------------------------------------------

function jxw_get_butik_opening_hours( int $post_id ): ?array {
    $raw = get_post_meta( $post_id, 'butik_aabentider_v2', true );
    if ( empty( $raw ) ) {
        return null;
    }
    $data = json_decode( $raw, true );
    if ( ! is_array( $data ) ) {
        return null;
    }
    return $data;
}

/**
 * Whether the shop follows centre special hours and holidays even with own weekday hours.
 */
function jxw_shop_follows_center_special_hours( int $post_id ): bool {
    $data = jxw_get_butik_opening_hours( $post_id );
    return ! empty( $data['follow_center_special'] );
}

/**
 * Default structured hours: inherit centre weekday hours.
 *
 * @return array{days: array<string, array{inherit: bool, status: string, from: string, to: string}>, exceptions: array<int, mixed>, follow_center_special: bool}
 */
function jxw_default_opening_hours_data(): array {
    $days = [];
    foreach ( array_keys( JXW_OH_DAYS ) as $day ) {
        $days[ $day ] = [
            'inherit' => true,
            'status'  => 'open',
            'from'    => '',
            'to'      => '',
        ];
    }

    return [
        'days'                  => $days,
        'exceptions'            => [],
        'follow_center_special' => false,
    ];
}

/**
 * Store whether a shop follows centre special hours and holidays.
 *
 * Existing weekday hours and shop exceptions are kept. Legacy HTML hours are
 * migrated first so the flag can take effect on the public shop page.
 */
function jxw_set_shop_follows_center_special_hours( int $post_id, bool $follow ): bool {
    if ( get_post_type( $post_id ) !== 'butiksside' ) {
        return false;
    }

    $data = jxw_get_butik_opening_hours( $post_id );
    if ( ! is_array( $data ) ) {
        $html = get_post_meta( $post_id, 'butik_aabentider', true );
        if ( is_string( $html ) && trim( $html ) !== '' ) {
            jxw_run_migration( $post_id, $html );
            $data = jxw_get_butik_opening_hours( $post_id );
        }
    }

    if ( ! is_array( $data ) ) {
        if ( ! $follow ) {
            return true;
        }
        $data = jxw_default_opening_hours_data();
    }

    if ( empty( $data['days'] ) || ! is_array( $data['days'] ) ) {
        $defaults       = jxw_default_opening_hours_data();
        $data['days']   = $defaults['days'];
    }
    if ( ! isset( $data['exceptions'] ) || ! is_array( $data['exceptions'] ) ) {
        $data['exceptions'] = [];
    }

    $data['follow_center_special'] = $follow;
    update_post_meta( $post_id, 'butik_aabentider_v2', wp_json_encode( $data ) );
    update_post_meta( $post_id, 'butik_aabentider_migrated', '1' );

    return true;
}

/**
 * Whether centre special hours should replace this day's hours.
 *
 * A checked shop-level flag applies even when the weekday does not inherit.
 */
function jxw_day_follows_center_special_hours( int $post_id, ?array $day_data ): bool {
    if ( jxw_shop_follows_center_special_hours( $post_id ) ) {
        return true;
    }

    return ! $day_data || ! empty( $day_data['inherit'] );
}

/**
 * Resolve effective hours for a single day, honouring the "inherit" flag.
 * Returns [ 'status' => 'open|closed', 'from' => 'HH:MM', 'to' => 'HH:MM' ]
 */
function jxw_resolve_day_hours( int $post_id, string $day ): array {
    $data = jxw_get_butik_opening_hours( $post_id );
    $day_data = $data['days'][ $day ] ?? null;

    if ( $day_data && empty( $day_data['inherit'] ) ) {
        return [
            'status' => $day_data['status'] ?? 'open',
            'from'   => $day_data['from'] ?? '',
            'to'     => $day_data['to'] ?? '',
        ];
    }

    // Inherit from center
    $heltlukket = get_option( $day . '_heltlukket', false );
    if ( $heltlukket ) {
        return [ 'status' => 'closed', 'from' => '', 'to' => '' ];
    }

    return [
        'status' => 'open',
        'from'   => get_option( $day . '_aaben', '' ),
        'to'     => get_option( $day . '_lukket', '' ),
    ];
}

/**
 * Returns the first active exception for $date (default: today), or null.
 */
function jxw_get_active_exception( int $post_id, string $date = '' ): ?array {
    if ( $date === '' ) {
        $date = current_time( 'Y-m-d' );
    }
    $data = jxw_get_butik_opening_hours( $post_id );
    if ( empty( $data['exceptions'] ) ) {
        return null;
    }
    foreach ( $data['exceptions'] as $exc ) {
        if (
            isset( $exc['from_date'], $exc['to_date'] ) &&
            $date >= $exc['from_date'] &&
            $date <= $exc['to_date']
        ) {
            return $exc;
        }
    }
    return null;
}

// ---------------------------------------------------------------------------
// HTML rendering
// ---------------------------------------------------------------------------

function jxw_render_butik_hours_html( int $post_id ): string {
    $data = jxw_get_butik_opening_hours( $post_id );
    if ( ! $data ) {
        return '';
    }

    $today_key  = jxw_oh_current_day_key();
    $exception  = jxw_get_active_exception( $post_id );

    $html = '';
    $week_dates = function_exists( 'centershop_current_week_dates_by_key' )
        ? centershop_current_week_dates_by_key()
        : [];

    if ( $exception ) {
        $label  = esc_html( $exception['label'] ?? 'Særlige åbningstider' );
        $status = $exception['status'] ?? 'closed';
        if ( $status === 'closed' ) {
            $from_fmt = $exception['from_date'] ? date_i18n( 'j. M Y', strtotime( $exception['from_date'] ) ) : '';
            $to_fmt   = $exception['to_date']   ? date_i18n( 'j. M Y', strtotime( $exception['to_date'] ) )   : '';
            $detail   = $from_fmt && $to_fmt ? '<span class="exception-dates">Fra: ' . $from_fmt . ' til: ' . $to_fmt . '</span>' : '';
            $html .= '<p class="butik-exception-row"><strong>' . $label . '</strong>' . $detail . '</p>';
        } else {
            $time_str = esc_html( $exception['from'] ?? '' ) . ' – ' . esc_html( $exception['to'] ?? '' );
            $html .= '<p class="butik-exception-row"><strong>' . $label . ':</strong> ' . $time_str . '</p>';
        }
    }

    $html .= '<table class="butik-aabentider-tabel">';
    foreach ( JXW_OH_DAYS as $key => $label ) {
        $hours      = jxw_resolve_day_hours( $post_id, $key );
        $date       = $week_dates[ $key ] ?? '';
        $note       = '';
        $day_data   = $data['days'][ $key ] ?? null;
        $follows_special = jxw_day_follows_center_special_hours( $post_id, $day_data );
        if ( $follows_special && $date !== '' && ! jxw_get_active_exception( $post_id, $date ) && function_exists( 'centershop_resolve_hours_for_date' ) ) {
            $center_hours = centershop_resolve_hours_for_date( $date );
            if ( ! empty( $center_hours['override'] ) ) {
                $override_open  = $center_hours['open'] ?? '';
                $override_close = $center_hours['close'] ?? '';
                if ( ! empty( $center_hours['closed'] ) || $override_open === '' || $override_close === '' ) {
                    $hours = [ 'status' => 'closed', 'from' => '', 'to' => '' ];
                } else {
                    $hours = [
                        'status' => 'open',
                        'from'   => $override_open,
                        'to'     => $override_close,
                    ];
                }
                $note = function_exists( 'centershop_format_ekstra_dato_note' )
                    ? centershop_format_ekstra_dato_note( $center_hours )
                    : '';
            }
        }
        $is_today   = ( $key === $today_key );
        $row_class  = $is_today ? ' class="idag"' : '';
        if ( $note !== '' ) {
            $row_class = $is_today ? ' class="idag ekstra-dato"' : ' class="ekstra-dato"';
        }

        if ( $hours['status'] === 'closed' ) {
            $time_str = '<span class="lukket">Lukket</span>';
        } else {
            $time_str = esc_html( $hours['from'] ) . ' – ' . esc_html( $hours['to'] );
        }

        $html .= '<tr' . $row_class . '>';
        $html .= '<td class="ugedag">' . esc_html( $label );
        if ( $note !== '' ) {
            $html .= '<span class="ekstra-dato-note">' . esc_html( $note ) . '</span>';
        }
        $html .= '</td>';
        $html .= '<td class="openhours">' . $time_str . '</td>';
        $html .= '</tr>';
    }
    $html .= '</table>';

    return $html;
}

// ---------------------------------------------------------------------------
// Schema.org JSON-LD
// ---------------------------------------------------------------------------

function jxw_output_butik_schema_json_ld( int $post_id ): string {
    $data = jxw_get_butik_opening_hours( $post_id );
    if ( ! $data ) {
        return '';
    }

    $name   = get_post_meta( $post_id, 'butik_payed_name', true );
    if ( empty( $name ) ) {
        $name = get_the_title( $post_id );
    }

    $opening_hours = [];
    foreach ( array_keys( JXW_OH_DAYS ) as $day ) {
        $hours     = jxw_resolve_day_hours( $post_id, $day );
        $schema_day = JXW_OH_SCHEMA_DAY_MAP[ $day ];

        if ( $hours['status'] === 'closed' ) {
            $opening_hours[] = [
                '@type'     => 'OpeningHoursSpecification',
                'dayOfWeek' => 'https://schema.org/' . $schema_day,
                'opens'     => '00:00',
                'closes'    => '00:00',
            ];
        } elseif ( $hours['from'] !== '' && $hours['to'] !== '' ) {
            $opening_hours[] = [
                '@type'     => 'OpeningHoursSpecification',
                'dayOfWeek' => 'https://schema.org/' . $schema_day,
                'opens'     => $hours['from'],
                'closes'    => $hours['to'],
            ];
        }
    }

    $special_hours = [];
    foreach ( $data['exceptions'] ?? [] as $exc ) {
        if ( empty( $exc['from_date'] ) || empty( $exc['to_date'] ) ) {
            continue;
        }
        $entry = [
            '@type'        => 'OpeningHoursSpecification',
            'validFrom'    => $exc['from_date'],
            'validThrough' => $exc['to_date'],
        ];
        if ( ( $exc['status'] ?? 'closed' ) === 'closed' ) {
            $entry['opens']  = '00:00';
            $entry['closes'] = '00:00';
        } else {
            $entry['opens']  = $exc['from'] ?? '00:00';
            $entry['closes'] = $exc['to'] ?? '00:00';
        }
        if ( ! empty( $exc['label'] ) ) {
            $entry['name'] = $exc['label'];
        }
        $special_hours[] = $entry;
    }

    $today = current_time( 'Y-m-d' );
    if ( function_exists( 'centershop_get_ekstra_datoer' ) && function_exists( 'centershop_weekday_key_for_date' ) ) {
        foreach ( centershop_get_ekstra_datoer() as $row ) {
            $date = $row['date'] ?? '';
            if ( $date === '' || $date < $today ) {
                continue;
            }
            if ( jxw_get_active_exception( $post_id, $date ) ) {
                continue;
            }
            $day_key  = centershop_weekday_key_for_date( $date );
            $day_data = $data['days'][ $day_key ] ?? null;
            if ( ! jxw_day_follows_center_special_hours( $post_id, $day_data ) ) {
                continue;
            }
            $entry = [
                '@type'        => 'OpeningHoursSpecification',
                'validFrom'    => $date,
                'validThrough' => $date,
            ];
            if ( ! empty( $row['closed'] ) ) {
                $entry['opens']  = '00:00';
                $entry['closes'] = '00:00';
            } else {
                $entry['opens']  = ( $row['open'] ?? '' ) !== '' ? $row['open'] : '00:00';
                $entry['closes'] = ( $row['close'] ?? '' ) !== '' ? $row['close'] : '00:00';
            }
            if ( ! empty( $row['label'] ) ) {
                $entry['name'] = $row['label'];
            }
            $special_hours[] = $entry;
        }
    }

    if ( function_exists( 'centershop_resolve_hours_for_date' ) && function_exists( 'centershop_weekday_key_for_date' ) ) {
        $schema_today = current_time( 'Y-m-d' );
        $schema_end   = gmdate( 'Y-m-d', strtotime( $schema_today . ' +60 days' ) );
        $cursor       = $schema_today;
        $seen_dates   = [];
        foreach ( $special_hours as $existing ) {
            if ( ! empty( $existing['validFrom'] ) ) {
                $seen_dates[ $existing['validFrom'] ] = true;
            }
        }
        while ( $cursor <= $schema_end ) {
            if ( empty( $seen_dates[ $cursor ] ) && ! jxw_get_active_exception( $post_id, $cursor ) ) {
                $day_key  = centershop_weekday_key_for_date( $cursor );
                $day_data = $data['days'][ $day_key ] ?? null;
                if ( jxw_day_follows_center_special_hours( $post_id, $day_data ) ) {
                    $resolved = centershop_resolve_hours_for_date( $cursor );
                    if ( ! empty( $resolved['override'] ) ) {
                        $entry = [
                            '@type'        => 'OpeningHoursSpecification',
                            'validFrom'    => $cursor,
                            'validThrough' => $cursor,
                        ];
                        if ( ! empty( $resolved['closed'] ) || ( $resolved['open'] ?? '' ) === '' || ( $resolved['close'] ?? '' ) === '' ) {
                            $entry['opens']  = '00:00';
                            $entry['closes'] = '00:00';
                        } else {
                            $entry['opens']  = $resolved['open'];
                            $entry['closes'] = $resolved['close'];
                        }
                        if ( ! empty( $resolved['label'] ) ) {
                            $entry['name'] = $resolved['label'];
                        }
                        $special_hours[] = $entry;
                    }
                }
            }
            $cursor = gmdate( 'Y-m-d', strtotime( $cursor . ' +1 day' ) );
        }
    }

    $schema = [
        '@context' => 'https://schema.org',
        '@type'    => 'LocalBusiness',
        'name'     => $name,
    ];

    if ( ! empty( $opening_hours ) ) {
        $schema['openingHoursSpecification'] = $opening_hours;
    }
    if ( ! empty( $special_hours ) ) {
        $schema['specialOpeningHoursSpecification'] = $special_hours;
    }

    return '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . '</script>';
}

function jxw_maybe_output_butik_schema() {
    if ( ! is_singular( 'butiksside' ) ) {
        return;
    }
    $post_id = get_the_ID();
    if ( ! $post_id ) {
        return;
    }
    // Only output if v2 data exists
    if ( jxw_get_butik_opening_hours( $post_id ) ) {
        echo "\n" . jxw_output_butik_schema_json_ld( $post_id ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD helper returns a script tag with encoded JSON.
    }
}
add_action( 'wp_head', 'jxw_maybe_output_butik_schema' );

// ---------------------------------------------------------------------------
// Migration: HTML → JSON
// ---------------------------------------------------------------------------

/**
 * Parse legacy HTML table into days array.
 * Expects rows like: <tr><td>Mandag</td><td>10:00 - 18:00</td></tr>
 *                or: <tr><td>Søndag</td><td>Lukket</td></tr>
 */
function jxw_parse_html_opening_hours( string $html ): array {
    $day_name_map = [
        'mandag'   => 'mandag',
        'tirsdag'  => 'tirsdag',
        'onsdag'   => 'onsdag',
        'torsdag'  => 'torsdag',
        'fredag'   => 'fredag',
        'lørdag'   => 'lordag',
        'lordag'   => 'lordag',
        'søndag'   => 'sondag',
        'sondag'   => 'sondag',
    ];

    $days = [];
    foreach ( array_keys( JXW_OH_DAYS ) as $key ) {
        $days[ $key ] = [ 'inherit' => false, 'status' => 'open', 'from' => '', 'to' => '' ];
    }

    // Match <tr>...<td>DayName</td>...<td>Hours</td>...</tr>
    if ( ! preg_match_all( '/<tr[^>]*>.*?<td[^>]*>(.*?)<\/td>.*?<td[^>]*>(.*?)<\/td>.*?<\/tr>/is', $html, $matches ) ) {
        return $days;
    }

    foreach ( $matches[1] as $idx => $day_cell ) {
        $day_raw  = strtolower( trim( wp_strip_all_tags( $day_cell ) ) );
        $time_raw = trim( wp_strip_all_tags( $matches[2][ $idx ] ) );
        $day_key  = $day_name_map[ $day_raw ] ?? null;

        if ( ! $day_key ) {
            continue;
        }

        if ( stripos( $time_raw, 'lukket' ) !== false ) {
            $days[ $day_key ] = [ 'inherit' => false, 'status' => 'closed', 'from' => '', 'to' => '' ];
        } elseif ( preg_match( '/(\d{1,2}:\d{2})\s*[-–]\s*(\d{1,2}:\d{2})/', $time_raw, $tm ) ) {
            $days[ $day_key ] = [
                'inherit' => false,
                'status'  => 'open',
                'from'    => $tm[1],
                'to'      => $tm[2],
            ];
        }
    }

    return $days;
}

/**
 * Auto-migration hook: runs on first save of a butiksside if not yet migrated.
 */
function jxw_maybe_migrate_opening_hours( int $post_id ) {
    if ( function_exists( 'centershop_is_updating_shop_post' ) && centershop_is_updating_shop_post() ) {
        return;
    }
    if ( get_post_type( $post_id ) !== 'butiksside' ) {
        return;
    }
    if ( get_post_meta( $post_id, 'butik_aabentider_migrated', true ) ) {
        return;
    }
    $html = get_post_meta( $post_id, 'butik_aabentider', true );
    if ( empty( $html ) ) {
        return;
    }
    jxw_run_migration( $post_id, $html );
}
add_action( 'save_post_butiksside', 'jxw_maybe_migrate_opening_hours' );

function jxw_run_migration( int $post_id, string $html ) {
    $existing = jxw_get_butik_opening_hours( $post_id );
    $days     = jxw_parse_html_opening_hours( $html );
    $data     = [
        'days'                  => $days,
        'exceptions'            => [],
        'follow_center_special' => is_array( $existing ) && ! empty( $existing['follow_center_special'] ),
    ];
    update_post_meta( $post_id, 'butik_aabentider_v2', wp_json_encode( $data ) );
    update_post_meta( $post_id, 'butik_aabentider_migrated', '1' );
}

/**
 * AJAX handler for the "Konvertér nu" admin button.
 */
function jxw_ajax_migrate_opening_hours() {
    check_ajax_referer( 'jxw_oh_migrate', 'nonce' );

    $post_id = intval( $_POST['post_id'] ?? 0 );
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( [ 'message' => 'Adgang nægtet.' ] );
    }

    $html = get_post_meta( $post_id, 'butik_aabentider', true );
    if ( empty( $html ) ) {
        wp_send_json_error( [ 'message' => 'Ingen HTML-åbningstider fundet.' ] );
    }

    jxw_run_migration( $post_id, $html );
    wp_send_json_success( [ 'message' => 'Konvertering fuldført. Siden genindlæses...' ] );
}
add_action( 'wp_ajax_jxw_migrate_opening_hours', 'jxw_ajax_migrate_opening_hours' );

// ---------------------------------------------------------------------------
// Save handler (new metabox)
// ---------------------------------------------------------------------------

function jxw_save_butik_v2_opening_hours( int $post_id ) {
    if ( function_exists( 'centershop_is_updating_shop_post' ) && centershop_is_updating_shop_post() ) {
        return;
    }
    if ( ! isset( $_POST['butik_v2_aabentider_nonce'] ) ) {
        return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['butik_v2_aabentider_nonce'] ) ), 'butik_v2_aabentider_action' ) ) {
        return;
    }
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }
    if ( isset( $_POST['butik_availability'] ) && 'for_rent' === $_POST['butik_availability'] ) {
        return;
    }

    $raw_days = isset( $_POST['butik_oh_days'] ) ? wp_unslash( $_POST['butik_oh_days'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
    $days     = [];

    foreach ( array_keys( JXW_OH_DAYS ) as $day ) {
        $inherit = ! empty( $raw_days[ $day ]['inherit'] );
        $status  = ( ( $raw_days[ $day ]['status'] ?? 'open' ) === 'closed' ) ? 'closed' : 'open';
        $from    = jxw_sanitize_time( $raw_days[ $day ]['from'] ?? '' );
        $to      = jxw_sanitize_time( $raw_days[ $day ]['to'] ?? '' );

        $days[ $day ] = [
            'inherit' => $inherit,
            'status'  => $status,
            'from'    => $from,
            'to'      => $to,
        ];
    }

    $raw_exceptions = isset( $_POST['butik_oh_exceptions'] ) ? wp_unslash( $_POST['butik_oh_exceptions'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
    $exceptions     = [];

    if ( is_array( $raw_exceptions ) ) {
        foreach ( $raw_exceptions as $exc ) {
            $from_date = jxw_sanitize_date( $exc['from_date'] ?? '' );
            $to_date   = jxw_sanitize_date( $exc['to_date'] ?? '' );
            if ( ! $from_date || ! $to_date ) {
                continue;
            }
            $status = ( ( $exc['status'] ?? 'closed' ) === 'open' ) ? 'open' : 'closed';
            $exceptions[] = [
                'from_date' => $from_date,
                'to_date'   => $to_date,
                'status'    => $status,
                'label'     => sanitize_text_field( $exc['label'] ?? '' ),
                'from'      => jxw_sanitize_time( $exc['from'] ?? '' ),
                'to'        => jxw_sanitize_time( $exc['to'] ?? '' ),
            ];
        }
    }

    $data = [
        'days'                   => $days,
        'exceptions'             => $exceptions,
        'follow_center_special'  => ! empty( $_POST['butik_oh_follow_center_special'] ),
    ];

    update_post_meta( $post_id, 'butik_aabentider_v2', wp_json_encode( $data ) );
    // Mark as migrated so auto-migration doesn't overwrite
    update_post_meta( $post_id, 'butik_aabentider_migrated', '1' );
}
add_action( 'save_post_butiksside', 'jxw_save_butik_v2_opening_hours' );

// ---------------------------------------------------------------------------
// Utility helpers
// ---------------------------------------------------------------------------

function jxw_sanitize_time( string $value ): string {
    $value = trim( $value );
    if ( preg_match( '/^\d{1,2}:\d{2}$/', $value ) ) {
        return $value;
    }
    return '';
}

function jxw_sanitize_date( string $value ): string {
    $value = trim( $value );
    if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
        return $value;
    }
    return '';
}

function jxw_oh_current_day_key(): string {
    $map = [
        1 => 'mandag',
        2 => 'tirsdag',
        3 => 'onsdag',
        4 => 'torsdag',
        5 => 'fredag',
        6 => 'lordag',
        0 => 'sondag',
    ];
    return $map[ (int) current_time( 'w' ) ] ?? 'mandag';
}

// ---------------------------------------------------------------------------
// Admin metabox UI
// ---------------------------------------------------------------------------

function jxw_opening_hours_v2_metabox_html( WP_Post $post ) {
    $post_id   = $post->ID;
    $migrated  = get_post_meta( $post_id, 'butik_aabentider_migrated', true );
    $data      = jxw_get_butik_opening_hours( $post_id );
    $days_data = $data['days'] ?? [];
    $exceptions = $data['exceptions'] ?? [];
    $follow_center_special = is_array( $data ) && ! empty( $data['follow_center_special'] );

    wp_nonce_field( 'butik_v2_aabentider_action', 'butik_v2_aabentider_nonce' );
    ?>

    <?php if ( ! $migrated ) : ?>
    <div class="jxw-oh-migration-notice">
        <p>
            <strong>Ikke migreret endnu.</strong>
            Denne butik bruger stadig HTML-åbningstider. Klik for at konvertere automatisk.
        </p>
        <button type="button" class="button button-secondary" id="jxw-migrate-btn" data-post-id="<?php echo esc_attr( $post_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'jxw_oh_migrate' ) ); ?>">
            Konvertér nu
        </button>
        <span class="jxw-oh-migrate-result" style="margin-left:10px;"></span>
    </div>
    <?php endif; ?>

    <p class="jxw-oh-follow-special">
        <label for="oh_follow_center_special">
            <input type="checkbox"
                   id="oh_follow_center_special"
                   name="butik_oh_follow_center_special"
                   value="1"
                   <?php checked( $follow_center_special ); ?> />
            <?php echo esc_html__( 'Følg centrets specielle åbningstider og helligdage', 'centershop_txtdomain' ); ?>
        </label>
        <span class="jxw-oh-follow-special-help">
            <?php echo esc_html__( 'Gælder også når de enkelte dage ikke følger centrets åbningstider. Butikkens egne undtagelser har stadig forrang.', 'centershop_txtdomain' ); ?>
        </span>
    </p>

    <table class="jxw-oh-table">
        <thead>
            <tr>
                <th>Dag</th>
                <th>Arv fra center</th>
                <th>Status</th>
                <th>Åbner</th>
                <th>Lukker</th>
                <th class="jxw-oh-center-hint-col">Centerets tider</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( JXW_OH_DAYS as $day_key => $day_label ) :
            $day_d   = $days_data[ $day_key ] ?? [ 'inherit' => true, 'status' => 'open', 'from' => '', 'to' => '' ];
            $inherit = ! empty( $day_d['inherit'] );
            $closed  = ( $day_d['status'] ?? 'open' ) === 'closed';

            // Center hint
            $c_closed = get_option( $day_key . '_heltlukket', false );
            $c_from   = get_option( $day_key . '_aaben', '' );
            $c_to     = get_option( $day_key . '_lukket', '' );
            $c_hint   = $c_closed ? 'Lukket' : ( $c_from && $c_to ? $c_from . ' – ' . $c_to : '(ikke sat)' );
        ?>
            <tr class="jxw-oh-day-row" data-day="<?php echo esc_attr( $day_key ); ?>">
                <td class="jxw-oh-day-name"><strong><?php echo esc_html( $day_label ); ?></strong></td>
                <td class="jxw-oh-inherit-col">
                    <label class="screen-reader-text" for="oh_inherit_<?php echo esc_attr( $day_key ); ?>">Arv</label>
                    <input type="checkbox"
                           id="oh_inherit_<?php echo esc_attr( $day_key ); ?>"
                           name="butik_oh_days[<?php echo esc_attr( $day_key ); ?>][inherit]"
                           value="1"
                           <?php checked( $inherit ); ?>
                           class="jxw-oh-inherit-toggle" />
                </td>
                <td class="jxw-oh-status-col">
                    <select name="butik_oh_days[<?php echo esc_attr( $day_key ); ?>][status]"
                            class="jxw-oh-status-select"
                            <?php echo disabled( $inherit, true, false ); ?>>
                        <option value="open"   <?php selected( ! $closed ); ?>>Åben</option>
                        <option value="closed" <?php selected( $closed ); ?>>Lukket</option>
                    </select>
                </td>
                <td>
                    <input type="time"
                           name="butik_oh_days[<?php echo esc_attr( $day_key ); ?>][from]"
                           value="<?php echo esc_attr( $day_d['from'] ?? '' ); ?>"
                           class="jxw-oh-time-input"
                           <?php echo disabled( ( $inherit || $closed ), true, false ); ?> />
                </td>
                <td>
                    <input type="time"
                           name="butik_oh_days[<?php echo esc_attr( $day_key ); ?>][to]"
                           value="<?php echo esc_attr( $day_d['to'] ?? '' ); ?>"
                           class="jxw-oh-time-input"
                           <?php echo disabled( ( $inherit || $closed ), true, false ); ?> />
                </td>
                <td class="jxw-oh-center-hint"><?php echo esc_html( $c_hint ); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <h4 style="margin-top:20px;">Midlertidige ændringer / ferielukket</h4>
    <table class="jxw-oh-exceptions-table widefat" id="jxw-oh-exceptions">
        <thead>
            <tr>
                <th>Fra dato</th>
                <th>Til dato</th>
                <th>Status</th>
                <th>Åbner</th>
                <th>Lukker</th>
                <th>Beskrivelse</th>
                <th></th>
            </tr>
        </thead>
        <tbody id="jxw-oh-exceptions-body">
        <?php foreach ( $exceptions as $idx => $exc ) : ?>
            <tr class="jxw-oh-exc-row">
                <td><input type="date" name="butik_oh_exceptions[<?php echo esc_attr( $idx ); ?>][from_date]" value="<?php echo esc_attr( $exc['from_date'] ?? '' ); ?>" class="jxw-oh-exc-input" /></td>
                <td><input type="date" name="butik_oh_exceptions[<?php echo esc_attr( $idx ); ?>][to_date]"   value="<?php echo esc_attr( $exc['to_date'] ?? '' ); ?>" class="jxw-oh-exc-input" /></td>
                <td>
                    <select name="butik_oh_exceptions[<?php echo esc_attr( $idx ); ?>][status]" class="jxw-oh-exc-status">
                        <option value="closed" <?php selected( ( $exc['status'] ?? 'closed' ) === 'closed' ); ?>>Lukket</option>
                        <option value="open"   <?php selected( ( $exc['status'] ?? '' ) === 'open' ); ?>>Åben</option>
                    </select>
                </td>
                <td><input type="time" name="butik_oh_exceptions[<?php echo esc_attr( $idx ); ?>][from]" value="<?php echo esc_attr( $exc['from'] ?? '' ); ?>" class="jxw-oh-exc-time" <?php echo disabled( ( ( $exc['status'] ?? 'closed' ) === 'closed' ), true, false ); ?> /></td>
                <td><input type="time" name="butik_oh_exceptions[<?php echo esc_attr( $idx ); ?>][to]"   value="<?php echo esc_attr( $exc['to'] ?? '' ); ?>" class="jxw-oh-exc-time" <?php echo disabled( ( ( $exc['status'] ?? 'closed' ) === 'closed' ), true, false ); ?> /></td>
                <td><input type="text" name="butik_oh_exceptions[<?php echo esc_attr( $idx ); ?>][label]" value="<?php echo esc_attr( $exc['label'] ?? '' ); ?>" placeholder="f.eks. Sommerlukket" class="jxw-oh-exc-input" /></td>
                <td><button type="button" class="button button-small jxw-oh-remove-exc">Fjern</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p>
        <button type="button" class="button" id="jxw-oh-add-exc">+ Tilføj undtagelse</button>
    </p>
    <?php
}

// ---------------------------------------------------------------------------
// Shop overview: quick flag for centre special hours
// ---------------------------------------------------------------------------

/**
 * Insert the special-hours column on the shop overview.
 *
 * @param array<string, string> $columns Existing columns.
 * @return array<string, string>
 */
function jxw_add_follow_special_list_column( array $columns ): array {
    $updated = [];
    foreach ( $columns as $key => $label ) {
        $updated[ $key ] = $label;
        if ( 'butik_status' === $key ) {
            $updated['butik_follow_special'] = jxw_follow_special_list_column_title();
        }
    }

    if ( ! isset( $updated['butik_follow_special'] ) ) {
        $updated['butik_follow_special'] = jxw_follow_special_list_column_title();
    }

    return $updated;
}
add_filter( 'manage_butiksside_posts_columns', 'jxw_add_follow_special_list_column', 20 );

/**
 * Column heading with a checkbox that toggles every shop on the current page.
 */
function jxw_follow_special_list_column_title(): string {
    $label = __( 'Specielle tider', 'centershop_txtdomain' );

    return '<label class="jxw-oh-list-follow-special-heading">'
        . '<input type="checkbox" class="jxw-oh-list-follow-special-all" />'
        . '<span>' . esc_html( $label ) . '</span>'
        . '</label>';
}

/**
 * Render the per-shop special-hours checkbox.
 *
 * @param string $column  Column key.
 * @param int    $post_id Shop ID.
 */
function jxw_render_follow_special_list_column( string $column, int $post_id ): void {
    if ( 'butik_follow_special' !== $column ) {
        return;
    }

    $follow = jxw_shop_follows_center_special_hours( $post_id );
    $label  = __( 'Følg centrets specielle åbningstider og helligdage', 'centershop_txtdomain' );
    ?>
    <label class="jxw-oh-list-follow-special-label">
        <input type="checkbox"
               class="jxw-oh-list-follow-special"
               data-post-id="<?php echo esc_attr( (string) $post_id ); ?>"
               value="1"
               <?php checked( $follow ); ?>
               <?php disabled( ! current_user_can( 'edit_post', $post_id ) ); ?> />
        <span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
    </label>
    <?php
}
add_action( 'manage_butiksside_posts_custom_column', 'jxw_render_follow_special_list_column', 10, 2 );

/**
 * Buttons that set or clear the flag for every shop.
 *
 * @param string $which Tablenav position.
 */
function jxw_follow_special_list_bulk_buttons( string $which ): void {
    if ( 'top' !== $which ) {
        return;
    }

    $screen = get_current_screen();
    if ( ! $screen || 'butiksside' !== $screen->post_type || 'edit-butiksside' !== $screen->id ) {
        return;
    }

    if ( ! current_user_can( 'edit_posts' ) ) {
        return;
    }
    ?>
    <div class="alignleft actions jxw-oh-list-follow-special-actions">
        <button type="button" class="button" data-jxw-follow-special-all="1">
            <?php echo esc_html__( 'Sæt specielle tider for alle', 'centershop_txtdomain' ); ?>
        </button>
        <button type="button" class="button" data-jxw-follow-special-all="0">
            <?php echo esc_html__( 'Fjern specielle tider for alle', 'centershop_txtdomain' ); ?>
        </button>
    </div>
    <?php
}
add_action( 'manage_posts_extra_tablenav', 'jxw_follow_special_list_bulk_buttons' );

/**
 * Bulk actions for the selected shops.
 *
 * @param array<string, string> $actions Existing bulk actions.
 * @return array<string, string>
 */
function jxw_follow_special_bulk_actions( array $actions ): array {
    $actions['jxw_follow_special_on']  = __( 'Følg centrets specielle tider', 'centershop_txtdomain' );
    $actions['jxw_follow_special_off'] = __( 'Følg ikke centrets specielle tider', 'centershop_txtdomain' );
    return $actions;
}
add_filter( 'bulk_actions-edit-butiksside', 'jxw_follow_special_bulk_actions' );

/**
 * Apply the special-hours flag to shops chosen in the bulk dropdown.
 *
 * @param string $redirect Redirect URL.
 * @param string $action   Bulk action key.
 * @param int[]  $post_ids Selected shop IDs.
 */
function jxw_handle_follow_special_bulk_action( string $redirect, string $action, array $post_ids ): string {
    if ( 'jxw_follow_special_on' !== $action && 'jxw_follow_special_off' !== $action ) {
        return $redirect;
    }

    $follow  = 'jxw_follow_special_on' === $action;
    $updated = 0;

    foreach ( $post_ids as $post_id ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
            continue;
        }
        if ( jxw_set_shop_follows_center_special_hours( $post_id, $follow ) ) {
            $updated++;
        }
    }

    return add_query_arg( 'jxw_follow_special_updated', $updated, $redirect );
}
add_filter( 'handle_bulk_actions-edit-butiksside', 'jxw_handle_follow_special_bulk_action', 10, 3 );

/**
 * Confirm how many shops were updated by a bulk action.
 */
function jxw_follow_special_bulk_notice(): void {
    if ( ! isset( $_GET['jxw_follow_special_updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin notice after redirect.
        return;
    }

    $screen = get_current_screen();
    if ( ! $screen || 'edit-butiksside' !== $screen->id ) {
        return;
    }

    $updated = absint( $_GET['jxw_follow_special_updated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin notice after redirect.
    echo '<div class="notice notice-success is-dismissible"><p>';
    echo esc_html(
        sprintf(
            /* translators: %d: number of shops */
            _n(
                'Specielle åbningstider er opdateret for %d butik.',
                'Specielle åbningstider er opdateret for %d butikker.',
                $updated,
                'centershop_txtdomain'
            ),
            $updated
        )
    );
    echo '</p></div>';
}
add_action( 'admin_notices', 'jxw_follow_special_bulk_notice' );

/**
 * Shop IDs the current user may edit.
 *
 * @return int[]
 */
function jxw_get_editable_shop_ids(): array {
    $ids = get_posts(
        [
            'post_type'      => 'butiksside',
            'post_status'    => [ 'publish', 'draft', 'pending', 'private', 'future' ],
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]
    );

    $editable = [];
    foreach ( $ids as $post_id ) {
        $post_id = (int) $post_id;
        if ( current_user_can( 'edit_post', $post_id ) ) {
            $editable[] = $post_id;
        }
    }

    return $editable;
}

/**
 * AJAX: save the special-hours flag for one shop, several shops, or every shop.
 */
function jxw_ajax_set_follow_center_special(): void {
    check_ajax_referer( 'jxw_oh_follow_center_special', 'nonce' );

    $follow = ! empty( $_POST['follow'] );
    $ids    = [];

    if ( ! empty( $_POST['all_shops'] ) ) {
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( [ 'message' => 'Adgang nægtet.' ], 403 );
        }
        $ids = jxw_get_editable_shop_ids();
    } else {
        $raw_ids = isset( $_POST['post_ids'] ) ? wp_unslash( $_POST['post_ids'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint below.
        if ( ! is_array( $raw_ids ) ) {
            $raw_ids = [ $raw_ids ];
        }
        foreach ( $raw_ids as $raw_id ) {
            $post_id = absint( $raw_id );
            if ( $post_id > 0 ) {
                $ids[] = $post_id;
            }
        }
    }

    if ( empty( $ids ) ) {
        wp_send_json_error( [ 'message' => 'Ingen butikker valgt.' ], 400 );
    }

    $updated = 0;
    foreach ( $ids as $post_id ) {
        if ( get_post_type( $post_id ) !== 'butiksside' || ! current_user_can( 'edit_post', $post_id ) ) {
            continue;
        }
        if ( jxw_set_shop_follows_center_special_hours( $post_id, $follow ) ) {
            $updated++;
        }
    }

    if ( 0 === $updated ) {
        wp_send_json_error( [ 'message' => 'Adgang nægtet.' ], 403 );
    }

    wp_send_json_success(
        [
            'updated' => $updated,
            'follow'  => $follow,
        ]
    );
}
add_action( 'wp_ajax_jxw_set_follow_center_special', 'jxw_ajax_set_follow_center_special' );

/**
 * Scripts and styles for the shop overview checkboxes.
 *
 * @param string $hook Current admin page hook.
 */
function jxw_enqueue_follow_special_list_assets( string $hook ): void {
    if ( 'edit.php' !== $hook ) {
        return;
    }

    $screen = get_current_screen();
    if ( ! $screen || 'butiksside' !== $screen->post_type ) {
        return;
    }

    $plugin_file = dirname( __DIR__ ) . '/jxw-mall.php';

    wp_enqueue_style(
        'jxw-opening-hours-list-admin',
        plugins_url( 'css/shop-list-admin.css', $plugin_file ),
        [],
        (string) filemtime( dirname( __DIR__ ) . '/css/shop-list-admin.css' )
    );

    wp_enqueue_script(
        'jxw-opening-hours-list-admin',
        plugins_url( 'js/opening-hours-list-admin.js', $plugin_file ),
        [],
        (string) filemtime( dirname( __DIR__ ) . '/js/opening-hours-list-admin.js' ),
        true
    );

    wp_localize_script(
        'jxw-opening-hours-list-admin',
        'jxwOhListAdmin',
        [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'jxw_oh_follow_center_special' ),
            'strings' => [
                'error'      => __( 'Kunne ikke gemme fluebenet. Prøv igen.', 'centershop_txtdomain' ),
                'confirmOn'  => __( 'Sæt fluebenet for alle butikker? Centrets specielle åbningstider og helligdage bliver så fulgt, også når butikken har egne ugedagstider.', 'centershop_txtdomain' ),
                'confirmOff' => __( 'Fjern fluebenet for alle butikker?', 'centershop_txtdomain' ),
            ],
        ]
    );
}
add_action( 'admin_enqueue_scripts', 'jxw_enqueue_follow_special_list_assets' );

<?php
/**
 * Route registry: maps URL slugs back to the exact values stored in the
 * listings table.
 *
 * Directory URLs are built with sanitize_title() of the stored values
 * ("St. Louis" → "st-louis", "Heating & Air" → "heating-air",
 * "São Paulo" → "sao-paulo"). That transformation is lossy, so the old
 * `str_replace('-', ' ', $slug)` reversal failed for any name containing
 * punctuation, and those city/state/niche pages rendered empty. This class
 * resolves a slug by comparing it against sanitize_title() of the distinct
 * stored values, optionally scoped to the parent levels (niche → country →
 * state → city), and caches the resulting maps.
 *
 * @package TurnKey_Directories
 * @since   3.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is $wpdb->prefix + constant; column names come from the fixed LEVELS whitelist; values are prepared placeholders; results are cached through TURNKEYDIR_Cache.

class TURNKEYDIR_Route_Registry {

    /**
     * Route level => listings-table column (whitelist).
     */
    const LEVELS = array(
        'niche'   => 'business_niche',
        'country' => 'country',
        'state'   => 'state',
        'city'    => 'city',
    );

    /**
     * Country slug aliases → spellings that may be stored in the table.
     * (Kept from the previous normalize_country_name() table.)
     */
    const COUNTRY_ALIASES = array(
        'us'             => array('US', 'United States', 'USA', 'United States of America'),
        'usa'            => array('US', 'United States', 'USA', 'United States of America'),
        'united-states'  => array('US', 'United States', 'USA', 'United States of America'),
        'ca'             => array('CA', 'Canada', 'CAN'),
        'can'            => array('CA', 'Canada', 'CAN'),
        'ru'             => array('RU', 'Russia', 'RUS', 'Russian Federation'),
        'rus'            => array('RU', 'Russia', 'RUS', 'Russian Federation'),
        'uk'             => array('UK', 'United Kingdom', 'GB', 'Great Britain'),
        'gb'             => array('UK', 'United Kingdom', 'GB', 'Great Britain'),
        'gbr'            => array('UK', 'United Kingdom', 'GB', 'Great Britain'),
        'united-kingdom' => array('UK', 'United Kingdom', 'GB', 'Great Britain'),
        'au'             => array('AU', 'Australia', 'AUS'),
        'aus'            => array('AU', 'Australia', 'AUS'),
        'de'             => array('DE', 'Germany', 'DEU'),
        'deu'            => array('DE', 'Germany', 'DEU'),
        'fr'             => array('FR', 'France', 'FRA'),
        'fra'            => array('FR', 'France', 'FRA'),
        'it'             => array('IT', 'Italy', 'ITA'),
        'ita'            => array('IT', 'Italy', 'ITA'),
        'es'             => array('ES', 'Spain', 'ESP'),
        'esp'            => array('ES', 'Spain', 'ESP'),
        'br'             => array('BR', 'Brazil', 'BRA'),
        'bra'            => array('BR', 'Brazil', 'BRA'),
        'mx'             => array('MX', 'Mexico', 'MEX'),
        'mex'            => array('MX', 'Mexico', 'MEX'),
    );

    /**
     * Per-request memo of slug maps.
     *
     * @var array
     */
    private static $maps = array();

    /**
     * Slug => stored values (most common first) for a level, optionally
     * scoped to already-resolved parent values.
     *
     * @param string $level One of the LEVELS keys.
     * @param array  $scope Level => stored values (resolved parents only).
     * @return array<string,string[]>
     */
    public static function map($level, $scope = array()) {
        if (!isset(self::LEVELS[$level])) {
            return array();
        }
        $scope = self::normalize_scope($scope, $level);
        $memo  = $level . '|' . md5(wp_json_encode($scope));
        if (isset(self::$maps[$memo])) {
            return self::$maps[$memo];
        }

        // The top-level niche map is consulted on every request (to decide
        // whether a URL is a directory URL), so it lives in one small
        // autoloaded option instead of costing a query per page view.
        $top_level = ('niche' === $level && empty($scope));
        if ($top_level) {
            $stored = get_option('turnkeydir_route_niches');
            if (is_array($stored) && isset($stored['gen'], $stored['map']) && (int) $stored['gen'] === TURNKEYDIR_Cache::generation()) {
                self::$maps[$memo] = (array) $stored['map'];
                return self::$maps[$memo];
            }
        }

        // Scope values are always stored values (never raw request input),
        // so the key space is bounded by the data itself.
        $map = TURNKEYDIR_Cache::remember('route_map_' . md5($memo), function () use ($level, $scope) {
            global $wpdb;
            $table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            $column = self::LEVELS[$level];

            $where  = array("{$column} IS NOT NULL", "{$column} != ''");
            $params = array();
            foreach ($scope as $scope_level => $values) {
                $where[] = self::LEVELS[$scope_level] . ' IN (' . implode(',', array_fill(0, count($values), '%s')) . ')';
                $params  = array_merge($params, $values);
            }

            $sql = "SELECT {$column} AS v, COUNT(*) AS c FROM {$table} WHERE " . implode(' AND ', $where)
                 . " GROUP BY {$column} ORDER BY c DESC";
            $rows = $params ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql);

            $out = array();
            foreach ((array) $rows as $row) {
                $slug = sanitize_title((string) $row->v);
                if ('' === $slug) {
                    continue;
                }
                $out[$slug][] = (string) $row->v;
            }
            return $out;
        }, 6 * HOUR_IN_SECONDS, true);

        self::$maps[$memo] = is_array($map) ? $map : array();
        if ($top_level) {
            update_option('turnkeydir_route_niches', array('gen' => TURNKEYDIR_Cache::generation(), 'map' => self::$maps[$memo]), true);
        }
        return self::$maps[$memo];
    }

    /**
     * Stored values that a slug stands for (empty array when unknown).
     *
     * @param string $level Level.
     * @param string $slug  URL slug (any case / encoding).
     * @param array  $scope Resolved parent values.
     * @return string[]
     */
    public static function values($level, $slug, $scope = array()) {
        $slug = sanitize_title(rawurldecode((string) $slug));
        if ('' === $slug) {
            return array();
        }
        $map = self::map($level, $scope);
        if (isset($map[$slug])) {
            return $map[$slug];
        }

        // Country aliases (usa → "US", uk → "United Kingdom", …).
        if ('country' === $level && isset(self::COUNTRY_ALIASES[$slug])) {
            $found = array();
            foreach ($map as $values) {
                foreach ($values as $stored) {
                    foreach (self::COUNTRY_ALIASES[$slug] as $alias) {
                        if (0 === strcasecmp($stored, $alias)) {
                            $found[] = $stored;
                        }
                    }
                }
            }
            return array_values(array_unique($found));
        }

        return array();
    }

    /**
     * The canonical URL slug for a stored value.
     *
     * @param string $value Stored value.
     * @return string
     */
    public static function slug($value) {
        return sanitize_title((string) $value);
    }

    /**
     * Display label for a slug: the most common stored spelling, or a
     * humanised slug when the value is unknown.
     *
     * @param string $level Level.
     * @param string $slug  Slug.
     * @param array  $scope Resolved parent values.
     * @return string
     */
    public static function label($level, $slug, $scope = array()) {
        $values = self::values($level, $slug, $scope);
        if (!empty($values)) {
            return $values[0];
        }
        return ucwords(str_replace('-', ' ', sanitize_title((string) $slug)));
    }

    /**
     * Append an `IN (...)` condition for a route level to a WHERE list and
     * record the resolved values in $scope for the next (child) level.
     *
     * When the slug can't be resolved, falls back to the historic
     * `str_replace('-', ' ', $slug)` value, so results are never worse than
     * before this class existed.
     *
     * @param array  $where  WHERE fragments (by reference).
     * @param array  $params Prepared-statement values (by reference).
     * @param string $level  Level.
     * @param string $slug   URL slug (or a stored value).
     * @param array  $scope  Resolved parent values (by reference; updated).
     * @return string[] The values used.
     */
    public static function add_condition(&$where, &$params, $level, $slug, &$scope = array()) {
        if (!isset(self::LEVELS[$level]) || '' === (string) $slug) {
            return array();
        }
        $values = self::values($level, $slug, $scope);
        if (empty($values)) {
            $values = array(str_replace('-', ' ', (string) $slug));
        }
        $where[] = self::LEVELS[$level] . ' IN (' . implode(',', array_fill(0, count($values), '%s')) . ')';
        foreach ($values as $value) {
            $params[] = $value;
        }
        $scope[$level] = $values;
        return $values;
    }

    /**
     * First stored value for a slug (or the historic fallback). For call
     * sites that bind a single `= %s` placeholder.
     *
     * @param string $level Level.
     * @param string $slug  Slug.
     * @param array  $scope Resolved parent values.
     * @return string
     */
    public static function value($level, $slug, $scope = array()) {
        $values = self::values($level, $slug, $scope);
        return !empty($values) ? $values[0] : str_replace('-', ' ', (string) $slug);
    }

    /**
     * Forget the per-request memo (after the cache generation changes).
     */
    public static function reset() {
        self::$maps = array();
    }

    /**
     * Keep only known parent levels with non-empty string values, in a
     * stable order, excluding the level being resolved.
     *
     * @param array  $scope Raw scope.
     * @param string $level Level being resolved.
     * @return array
     */
    private static function normalize_scope($scope, $level) {
        $out = array();
        foreach (array_keys(self::LEVELS) as $scope_level) {
            if ($scope_level === $level) {
                break; // only parents of $level
            }
            if (!empty($scope[$scope_level]) && is_array($scope[$scope_level])) {
                $values = array_values(array_filter(array_map('strval', $scope[$scope_level]), 'strlen'));
                if ($values) {
                    sort($values);
                    $out[$scope_level] = $values;
                }
            }
        }
        return $out;
    }
}

add_action('turnkeydir_cache_flushed', array('TURNKEYDIR_Route_Registry', 'reset'));

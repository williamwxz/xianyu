<?php
namespace addon\baijia_tools\app\service\core;

/**
 * Pure helpers for the movie catalog tabs (热映 / 即将上映 / 附近影院).
 * Supplier (好京客 movie/hotlist) field names for release date / presale status are not documented
 * locally, so several likely names are read defensively.
 */
class MovieCatalog
{
    public const DATE_FIELDS = ['publishDate', 'releaseDate', 'showDate', 'openDay', 'openDate', 'publishTime', 'releaseTime', 'pubDate', 'rt'];
    public const PRESALE_FIELDS = ['isPresale', 'presale', 'isPreSale', 'preSale', 'isPreSell', 'presell'];
    public const STATUS_FIELDS = ['showStatus', 'status', 'filmStatus', 'showStateText', 'showSt', 'releaseStatus'];

    public static function tab(string $tab): string
    {
        return in_array($tab, ['hot', 'soon', 'cinema'], true) ? $tab : 'hot';
    }

    /** Normalizes a supplier date value to Y-m-d (Asia/Shanghai), or '' when not parseable. */
    public static function normalizeDate($value): string
    {
        if ($value === null || $value === '' || is_bool($value) || is_array($value)) return '';
        $tz = new \DateTimeZone('Asia/Shanghai');
        $text = trim((string)$value);
        if (preg_match('/^\d+$/', $text)) {
            if (strlen($text) === 8) {
                $d = \DateTime::createFromFormat('!Ymd', $text, $tz);
                return $d && $d->format('Ymd') === $text ? $d->format('Y-m-d') : '';
            }
            $n = (int)$text;
            if ($n >= 1000000000000) $n = intdiv($n, 1000);
            if ($n < 1000000000) return '';
            return (new \DateTime('@' . $n))->setTimezone($tz)->format('Y-m-d');
        }
        if (preg_match('/(\d{4})\s*[-\/.年]\s*(\d{1,2})\s*[-\/.月]\s*(\d{1,2})/u', $text, $m)
            && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        }
        return '';
    }

    public static function releaseDate(array $item): string
    {
        foreach (self::DATE_FIELDS as $field) {
            $date = self::normalizeDate($item[$field] ?? null);
            if ($date !== '') return $date;
        }
        return '';
    }

    /** Explicit presale / upcoming marker from the supplier, if any. */
    public static function explicitUpcoming(array $item): bool
    {
        foreach (self::PRESALE_FIELDS as $field) {
            if (in_array($item[$field] ?? null, [true, 1, '1', 'true', 'Y', 'y'], true)) return true;
        }
        foreach (self::STATUS_FIELDS as $field) {
            $value = $item[$field] ?? null;
            if (is_string($value) && preg_match('/预售|即将|待映|未上映|coming|upcoming|presale/iu', $value)) return true;
        }
        return false;
    }

    public static function today(): string
    {
        return (new \DateTime('now', new \DateTimeZone('Asia/Shanghai')))->format('Y-m-d');
    }

    public static function isUpcoming(array $item, string $today): bool
    {
        $date = self::releaseDate($item);
        if ($date !== '' && $date > $today) return true;
        return self::explicitUpcoming($item);
    }

    /** Maps a raw hotlist row to the API film row. Returns null for rows without filmId. */
    public static function filmRow(array $item, string $today): ?array
    {
        if (empty($item['filmId'])) return null;
        $pic = (string)($item['pic'] ?? '');
        return [
            'id' => (string)$item['filmId'],
            'name' => (string)($item['name'] ?? $item['filmName'] ?? ''),
            'genre' => $item['filmTypes'] ?? '',
            'duration' => $item['duration'] ?? '',
            'poster' => str_starts_with($pic, 'https://') ? $pic : '',
            'release_date' => self::releaseDate($item),
            'upcoming' => self::isUpcoming($item, $today),
        ];
    }

    /** Filters mapped film rows by tab: soon = upcoming, hot = the rest. */
    public static function filterFilms(array $rows, string $tab): array
    {
        $soon = $tab === 'soon';
        $out = array_values(array_filter($rows, static fn(array $row) => !empty($row['upcoming']) === $soon));
        if ($soon) {
            $key = static fn(array $row) => $row['release_date'] === '' ? '9999-99-99' : $row['release_date'];
            usort($out, static fn(array $a, array $b) => strcmp($key($a), $key($b)));
        }
        return $out;
    }

    /** Numeric sort key (meters when unit known) from a supplier distance value; PHP_INT_MAX when unknown. */
    public static function distanceKey($value): float
    {
        if (is_int($value) || is_float($value)) return (float)$value;
        if (!is_string($value) || !preg_match('/([\d.]+)\s*(km|公里|千米|m|米)?/iu', $value, $m) || !is_numeric($m[1])) return (float)PHP_INT_MAX;
        $n = (float)$m[1];
        $unit = strtolower($m[2] ?? '');
        return in_array($unit, ['km', '公里', '千米'], true) ? $n * 1000 : $n;
    }

    /**
     * Merges cinema rows from several showlist responses (one per film), unique by id,
     * sorted by distance when known, otherwise in first-seen order.
     */
    public static function mergeCinemas(array $lists, int $limit = 50): array
    {
        $seen = [];
        $order = 0;
        foreach ($lists as $rows) {
            foreach ($rows as $row) {
                $id = (string)($row['id'] ?? '');
                if ($id === '' || isset($seen[$id])) continue;
                $seen[$id] = ['row' => $row, 'order' => $order++, 'key' => self::distanceKey($row['distance'] ?? '')];
            }
        }
        $items = array_values($seen);
        usort($items, static fn(array $a, array $b) => [$a['key'], $a['order']] <=> [$b['key'], $b['order']]);
        return array_slice(array_column($items, 'row'), 0, $limit);
    }
}

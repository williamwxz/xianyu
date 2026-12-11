<?php
require __DIR__.'/../app/service/core/MovieCatalog.php';
use addon\baijia_tools\app\service\core\MovieCatalog;
function same($actual, $expected, $label) {
    if ($actual !== $expected) throw new RuntimeException($label.': unexpected '.json_encode($actual, JSON_UNESCAPED_UNICODE));
}

same(MovieCatalog::tab('soon'), 'soon', 'tab soon');
same(MovieCatalog::tab('cinema'), 'cinema', 'tab cinema');
same(MovieCatalog::tab('bogus'), 'hot', 'tab fallback');

same(MovieCatalog::normalizeDate('2026-12-20'), '2026-12-20', 'iso');
same(MovieCatalog::normalizeDate('2026-12-20 00:00:00'), '2026-12-20', 'datetime');
same(MovieCatalog::normalizeDate('2026年1月5日上映'), '2026-01-05', 'chinese');
same(MovieCatalog::normalizeDate('20261220'), '2026-12-20', 'Ymd');
same(MovieCatalog::normalizeDate('20261340'), '', 'bad Ymd');
same(MovieCatalog::normalizeDate(1797436800), '2026-12-17', 'unix seconds (Shanghai)');
same(MovieCatalog::normalizeDate('1797436800000'), '2026-12-17', 'unix ms');
same(MovieCatalog::normalizeDate('1'), '', 'status-like number');
same(MovieCatalog::normalizeDate('12月20日'), '', 'no year');

$today = '2026-12-10';
$films = array_map(fn($r) => MovieCatalog::filmRow($r, $today), [
    ['filmId' => 1, 'name' => '热映A', 'publishDate' => '2026-11-20', 'pic' => 'https://x/a.jpg'],
    ['filmId' => 2, 'name' => '复仇者联盟5', 'releaseDate' => '2027-05-01'],
    ['filmId' => 3, 'name' => '预售B', 'isPresale' => 1],
    ['filmId' => 4, 'name' => '无日期C'],
    ['filmId' => 5, 'name' => '即将D', 'showStatus' => '即将上映', 'openDay' => '20261225', 'pic' => 'http://insecure'],
    ['filmId' => 6, 'name' => '今天上映', 'releaseDate' => '2026-12-10'],
]);
same($films[0]['poster'], 'https://x/a.jpg', 'https poster');
same($films[4]['poster'], '', 'http poster dropped');
same($films[1]['release_date'], '2027-05-01', 'release_date');
same(array_column(MovieCatalog::filterFilms($films, 'hot'), 'name'), ['热映A', '无日期C', '今天上映'], 'hot tab');
same(array_column(MovieCatalog::filterFilms($films, 'soon'), 'name'), ['即将D', '复仇者联盟5', '预售B'], 'soon tab sorted by date, undated last');
same(MovieCatalog::filmRow(['name' => 'x'], $today), null, 'no filmId');

$noDates = [MovieCatalog::filmRow(['filmId' => 9, 'name' => 'A'], $today)];
same(count(MovieCatalog::filterFilms($noDates, 'hot')), 1, 'no date -> hot');
same(MovieCatalog::filterFilms($noDates, 'soon'), [], 'no date -> soon empty');

same(MovieCatalog::distanceKey('1.2km'), 1200.0, 'km');
same(MovieCatalog::distanceKey('850m'), 850.0, 'm');
same(MovieCatalog::distanceKey('3.5公里'), 3500.0, 'gongli');
same(MovieCatalog::distanceKey(''), (float)PHP_INT_MAX, 'unknown');

$merged = MovieCatalog::mergeCinemas([
    [['id' => 'a', 'name' => 'A', 'distance' => '2.1km'], ['id' => 'b', 'name' => 'B', 'distance' => '500m']],
    [['id' => 'a', 'name' => 'A dup', 'distance' => '2.1km'], ['id' => 'c', 'name' => 'C', 'distance' => '1km'], ['id' => 'd', 'name' => 'D', 'distance' => '']],
    [['id' => '', 'name' => 'bad']],
]);
same(array_column($merged, 'name'), ['B', 'C', 'A', 'D'], 'merged unique by distance');
same(count(MovieCatalog::mergeCinemas([[['id' => 'a'], ['id' => 'b'], ['id' => 'c']]], 2)), 2, 'limit');
same(array_column(MovieCatalog::mergeCinemas([[['id' => 'x', 'distance' => ''], ['id' => 'y', 'distance' => '']]]), 'id'), ['x', 'y'], 'unlocated keeps order');

echo "PASS movie catalog tabs: date parsing, hot/soon split, cinema merge\n";

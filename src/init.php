<?php
declare(strict_types=1);
const ROOT = __DIR__.'/..';
const CATEGORIES = ['constitution','act','rules','ordinance','directive','procedure','records'];
const EG_REV = 'f9972ac22e696a105c482202646979e33e4b5a1e';
umask(0077);
ini_set('display_errors', '0');

function cfg(string $name, string $default = ''): string {
    static $values = null;
    if ($values === null) {
        $values = [];
        if (is_file(ROOT.'/.env')) {
            foreach (file(ROOT.'/.env', FILE_IGNORE_NEW_LINES) as $line) {
                if (preg_match('/^([A-Z_0-9]+)=(.*)$/D', $line, $m)) $values[$m[1]] = trim($m[2]);
            }
        }
    }
    $path=getenv($name.'_FILE');
    if($path!==false && $path!==''){
        if(!preg_match('~^/run/secrets/[a-z0-9_]+$~D',$path)||!is_readable($path))throw new RuntimeException('Secret mount unavailable');
        $file=file_get_contents($path,false,null,0,8193);
        if($file===false||strlen($file)>8192)throw new RuntimeException('Secret size');
        return trim($file);
    }
    $v = getenv($name);
    return $v !== false ? $v : ($values[$name] ?? $default);
}
function json(mixed $x): string {
    return json_encode($x, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
function rows(PDO $db, string $sql, array $params=[]): array {
    $q = $db->prepare($sql);
    $q->execute($params);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}
function corpus(): PDO {
    $path = ROOT.'/var/corpus.sqlite';
    if (!is_file($path)) throw new RuntimeException('Build the corpus first');
    $db = new PDO('sqlite:'.$path, null, null, [PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY]);
    $db->exec('PRAGMA query_only=ON');
    return $db;
}
function state(): PDO {
    $db = new PDO('sqlite:'.ROOT.'/var/state.sqlite');
    $db->exec('PRAGMA busy_timeout=2500;
        CREATE TABLE IF NOT EXISTS quota (bucket TEXT PRIMARY KEY, expires INTEGER, hits INTEGER);
        CREATE TABLE IF NOT EXISTS checkpoints (name TEXT PRIMARY KEY, cursor INTEGER)');
    return $db;
}
class Throttled extends RuntimeException {}
function charge(PDO $db, string $scope, int $limit, int $seconds): void {
    $now = time();
    $end = (intdiv($now,$seconds)+1)*$seconds;
    $st = $db->prepare('INSERT INTO quota VALUES(?,?,1) ON CONFLICT(bucket) DO UPDATE SET hits=hits+1 RETURNING hits');
    $st->execute([$scope.':'.$end, $end]);
    $hits = (int)$st->fetchColumn();
    $st->closeCursor();
    if (random_int(1,100) === 1) $db->exec('DELETE FROM quota WHERE expires < '.$now);
    if ($hits > $limit) throw new Throttled('Rate limit', $end-$now);
}
function webBudget(): int {
    $seconds=filter_var(cfg('AI_TIMEOUT_SECONDS','22'),FILTER_VALIDATE_INT);
    return $seconds===false ? 22 : max(5,min(90,$seconds));
}
function providers(): array {
    $names = array_filter(array_map('trim',explode(',',cfg('PROVIDERS'))));
    if (array_diff($names,['google','groq','openrouter'])) throw new RuntimeException('Unknown provider');
    return array_values(array_unique($names));
}
require_once __DIR__.'/evidence.php';
require_once __DIR__.'/grounding.php';
require_once __DIR__.'/second.php';
require_once __DIR__.'/project.php';
require_once __DIR__.'/topics.php';
require_once __DIR__.'/cloud.php';
require_once __DIR__.'/search.php';
require_once __DIR__.'/pipeline.php';
require_once __DIR__.'/cache.php';

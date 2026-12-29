<?php
if (PHP_SAPI!=='cli') exit(1);
umask(0077);
$root=dirname(__DIR__);
foreach (['pdo_sqlite','mbstring','curl','pdo_mysql','sodium'] as $ext) {
    if (!extension_loaded($ext)) throw new RuntimeException("Missing $ext");
}
(new PDO('sqlite::memory:'))->exec('CREATE VIRTUAL TABLE probe USING fts5(value)');
if (!is_file($root.'/.env')) {
    $config=str_replace("APP_SECRET=\n","APP_SECRET=".bin2hex(random_bytes(32))."\n",file_get_contents($root.'/.env.example'));
    $f=fopen($root.'/.env','x');
    fwrite($f,$config); fclose($f);
}
if (!is_dir($root.'/var')) mkdir($root.'/var',0700);
if (!is_link($root.'/var')) chmod($root.'/var',0700);
echo "PHP prerequisites OK. Existing credentials preserved.\n";

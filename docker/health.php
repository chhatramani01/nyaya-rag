<?php
$fp=@fsockopen('127.0.0.1',8080,$errno,$error,3);
if(!$fp)exit(1);
stream_set_timeout($fp,4);
fwrite($fp,"GET / HTTP/1.0\r\nHost: localhost\r\nConnection: close\r\n\r\n");
if(!str_contains((string)fgets($fp),' 200 '))exit(1);
fclose($fp);
require '/srv/app/src/init.php';
if(strlen(cfg('APP_SECRET'))<32 || (int)corpus()->query('SELECT passages FROM meta')->fetchColumn()!==41217)exit(1);
if(cfg('DB_NAME')!==''){
    require ROOT.'/src/saas.php';
    tenantDb()->query('SELECT id FROM users LIMIT 0');
}

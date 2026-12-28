<?php
require __DIR__.'/../src/init.php';
require ROOT.'/src/saas.php';
if (PHP_SAPI!=='cli'||!filter_var($argv[1]??'', FILTER_VALIDATE_EMAIL)) exit(2);
$db=tenantDb();
$q=$db->prepare('UPDATE users SET is_admin=1 WHERE email=?');
$q->execute([$argv[1]]);
echo $q->rowCount()." account promoted. Verify the account belongs to you.\n";

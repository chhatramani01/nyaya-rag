<?php
require __DIR__.'/../src/init.php';
require ROOT.'/src/saas.php';
if (!str_ends_with(cfg('DB_NAME'),'_test')) exit(2);
$db=tenantDb();
$db->beginTransaction();
executeSql($db,'INSERT INTO users(email,pass_hash) VALUES(?,?)',[bin2hex(random_bytes(8)).'@example.org','none']);
$u=account($db,(int)$db->lastInsertId());
$u['limit']=1;
consume($db,$u);
try { consume($db,$u); throw new RuntimeException('quota bypass'); }
catch(Deny $e) { if ($e->getCode()!==429) throw $e; }
$text='गोप्य परीक्षण';
$c=encryptField(1,$text);
if ($c===encryptField(1,$text) || decryptField(1,$c)!==$text) throw new RuntimeException('storage');
try { decryptField(2,$c);throw new LogicException('owner mismatch'); } catch (RuntimeException) {}
$db->rollBack();
echo "Quota and field protection checks passed\n";

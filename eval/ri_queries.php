<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/init.php';
foreach(file(__DIR__.'/v4/questions.tsv',FILE_IGNORE_NEW_LINES) as $i=>$line){
    [$doc,$num,,$q]=explode("\t",$line);
    if($doc==='-')continue;
    $cat=explode('-',$doc)[0];
    $v=null;
    try{$v=randomIndex(enrich($q,plan($q,$cat)[2]));}catch(ServiceFailure){}
    echo json(['id'=>$i+1,'category'=>$cat,'target'=>$doc.':section-'.$num,'vector'=>$v])."\n";
}

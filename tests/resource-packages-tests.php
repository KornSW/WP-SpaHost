<?php
use KornSW\SpaHost\Apps\AppManifest;
use KornSW\SpaHost\Apps\ResourcePackages;
$h=str_repeat('a',64);
$p=['id'=>'game','ref'=>str_repeat('b',40),'mountPath'=>'gamedata/','chunks'=>[['asset'=>'resource-packs/game/part-000.zip','bytes'=>100,'sha256'=>$h,'files'=>[['path'=>'data/bil.gmp','bytes'=>12,'sha256'=>$h]]]]];
$e=[];$m=AppManifest::parse(['id'=>'game','access'=>'restricted','resourcePackages'=>[$p]],'game',$e);
TestRun::check($m!==null&&$e===[],'Accept pinned resource package');
TestRun::equals($h,$m?->resourcePackages['game']['chunks'][0]['files']['data/bil.gmp']['sha256']??null,'Preserve resource hash');
$e=[];AppManifest::parse(['id'=>'game','access'=>'public','resourcePackages'=>[$p]],'game',$e);TestRun::check(count($e)>0,'Reject public package');
foreach(['../x.bin','data/x.php','data/x.html','data/x.js'] as $bad){
  $x=$p;$x['chunks'][0]['files'][0]['path']=$bad;$e=[];ResourcePackages::parse([$x],$e);TestRun::check(count($e)>0,'Reject resource path '.$bad);
}
$x=$p;$x['chunks'][0]['files'][]=$x['chunks'][0]['files'][0];$e=[];ResourcePackages::parse([$x],$e);TestRun::check(count($e)>0,'Reject duplicate resource path');

TestRun::equals('RP_GITHUB_404',ResourcePackages::githubStatusCode(404),'Private GitHub missing/denied diagnostic');
TestRun::equals('RP_GITHUB_401',ResourcePackages::githubStatusCode(401),'Token diagnostic');
TestRun::equals('RP_STORAGE_UNPROTECTED',ResourcePackages::errorCode(new \RuntimeException('Application storage is not confirmed protected.')),'Protection diagnostic');
TestRun::equals('RP_INTERNAL',ResourcePackages::errorCode(new \RuntimeException('secret must not escape')),'Unknown exception redacted');
TestRun::equals('RP_ARCHIVE_HASH',ResourcePackages::errorCode(new \RuntimeException('Resource archive checksum or size mismatch.')),'Archive integrity diagnostic');
TestRun::check(str_contains(\KornSW\SpaHost\Admin\ResourceDiagnostics::describe('RP_GITHUB_404'),'private'),'Remediation for private repository 404');

$d=['protocol'=>'kornsw-spahost-update/1','appId'=>'game','version'=>'0.1.23','asset'=>'game.zip','bytes'=>100,'sha256'=>str_repeat('a',64)];
TestRun::equals($d,\KornSW\SpaHost\Apps\GitHubAppUpdates::validateDescriptor($d,'game'),'Valid application update descriptor');
foreach(['appId'=>'other','asset'=>'../game.zip','version'=>'latest','bytes'=>100000001,'sha256'=>'bad'] as $k=>$bad){
  $x=$d;$x[$k]=$bad;$rejected=false;
  try{\KornSW\SpaHost\Apps\GitHubAppUpdates::validateDescriptor($x,'game');}catch(\RuntimeException $e){$rejected=true;}
  TestRun::check($rejected,'Reject invalid update descriptor '.$k);
}

TestRun::check(str_contains(\KornSW\SpaHost\Apps\GitHubAppUpdates::explain('AU_RELEASE_MISSING'),'Repository accessible'),'Missing release distinct from repository access');
TestRun::check(str_contains(\KornSW\SpaHost\Apps\GitHubAppUpdates::explain('AU_REPOSITORY_404'),'token'),'Repository access remediation');

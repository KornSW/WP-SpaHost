<?php
declare(strict_types=1);
namespace KornSW\SpaHost\Admin;

use KornSW\SpaHost\Apps\AppDirectory;
use KornSW\SpaHost\Apps\HostedApp;
use KornSW\SpaHost\Apps\ResourcePackages;

final class ResourceDiagnostics {
  public const OPTION='kornsw_spahost_resource_diagnostics';
  public const PROTOCOL='kornsw-resource-diagnostics/1';

  public static function describe(string $code): string {
    return match($code) {
      'RP_PUBLIC_ACCESS'=>'Select member, restricted or admin access.',
      'RP_SOURCE_MISSING'=>'Save a private repository and read-only Contents token.',
      'RP_STORAGE_UNPROTECTED'=>'Run the deployment protection check. Do not bypass storage protection.',
      'RP_STORAGE_WRITE'=>'Check webspace permissions, PHP temporary storage and free disk space.',
      'RP_BUSY'=>'Another request is preparing this chunk. Retry.',
      'RP_CACHE_INCOMPLETE'=>'The cached chunk is incomplete; inspect storage before repair.',
      'RP_ZIP_MISSING'=>'Enable the PHP ZIP extension.',
      'RP_GITHUB_401'=>'Token rejected or expired. Replace it.',
      'RP_GITHUB_403'=>'Check token permissions, organization approval, SSO or API rate limit.',
      'RP_GITHUB_404'=>'Check repository, token access, pinned revision and asset path. GitHub may hide private resources as 404.',
      'RP_GITHUB_429'=>'GitHub rate limit. Retry later.',
      'RP_GITHUB_HTTP'=>'Unexpected GitHub HTTP response.',
      'RP_GITHUB_TRANSPORT'=>'WordPress cannot reach GitHub (DNS, TLS, firewall or timeout).',
      'RP_ARCHIVE_HASH'=>'Archive size or SHA-256 differs from the manifest.',
      'RP_ARCHIVE_INVALID'=>'ZIP entries or declared file sizes do not match.',
      'RP_FILE_HASH'=>'Extracted file SHA-256 differs from the manifest.',
      'RP_OK'=>'Verified successfully.',
      default=>'Unexpected internal error. Inspect PHP logs without exposing credentials.',
    };
  }

  public static function snapshot(HostedApp $app,AppDirectory $directory): array {
    $b=ResourcePackages::binding($app->id);
    $protection=(new ProtectionCheck($directory))->getResult(false);
    $chunks=[];$ready=0;$bytes=0;$readyBytes=0;
    foreach($app->manifest?->resourcePackages??[] as $p) foreach($p['chunks'] as $i=>$c){
      $state=ResourcePackages::cacheState(ResourcePackages::cacheBase($app,$p,$c),$c);
      $expanded=array_sum(array_column($c['files'],'bytes'));
      $bytes+=$expanded;
      if($state==='ready'){$ready++;$readyBytes+=$expanded;}
      $chunks[]=['package'=>$p['id'],'index'=>$i,'asset'=>$c['asset'],'ref'=>$p['ref'],'state'=>$state,'bytes'=>$expanded,'files'=>count($c['files'])];
    }
    $stored=get_option(self::OPTION,[]);
    $last=is_array($stored)?($stored[$app->id]??null):null;
    return ['protocol'=>self::PROTOCOL,'app'=>$app->id,'version'=>$app->manifest?->version,'access'=>$app->access,
      'enabled'=>$app->enabled,'offlineRequested'=>$app->offlineRequested,'repository'=>$b['repository']??null,'tokenConfigured'=>!empty($b['token']),
      'protection'=>$protection['status'],'protectionChecked'=>$protection['checkedUtc'],'storageWritable'=>is_writable($directory->getPath()),
      'freeBytes'=>disk_free_space($directory->getPath())?:null,'zipAvailable'=>class_exists(\ZipArchive::class),
      'readyChunks'=>$ready,'totalChunks'=>count($chunks),'readyBytes'=>$readyBytes,'totalBytes'=>$bytes,'chunks'=>$chunks,'lastTest'=>$last];
  }

  // Explicit admin POST only. Tests the same production resolver, one bounded chunk per request.
  public static function test(HostedApp $app,string $package,int $index): array {
    $p=$app->manifest?->resourcePackages[$package]??null;
    $c=$p['chunks'][$index]??null;
    if(!$c)throw new \InvalidArgumentException('Unknown resource chunk.');
    $path=array_key_first($c['files']);
    $code='RP_OK';
    try {
      $file=ResourcePackages::resolve($app,[$p,$c,$path]);
      if(hash_file('sha256',$file)!==$c['files'][$path]['sha256']) throw new \RuntimeException('Extracted resource checksum mismatch.');
    }catch(\Throwable $e){$code=ResourcePackages::errorCode($e);}
    $result=['time'=>gmdate('c'),'package'=>$package,'index'=>$index,'code'=>$code,'detail'=>self::describe($code)];
    $all=get_option(self::OPTION,[]);if(!is_array($all))$all=[];
    $all[$app->id]=$result;update_option(self::OPTION,$all,false);
    return $result;
  }
}

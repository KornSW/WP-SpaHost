<?php
declare(strict_types=1);
namespace KornSW\SpaHost\Apps;

/** Explicitly authorized, app-scoped GitHub release updates. No browser tokens or arbitrary URL input. */
final class GitHubAppUpdates {
  public const OPTION='kornsw_spahost_app_updates';
  public const MAX_BYTES=100000000;
  public static function config(string $id): array {
    $all=get_option(self::OPTION,[]);
    return is_array($all)&&is_array($all[$id]??null)?$all[$id]:[];
  }
  public static function save(string $id,string $mode,string $repo,string $token): void {
    if(!preg_match(AppManifest::ID_PATTERN,$id)||!in_array($mode,['off','shared','separate'],true))throw new \RuntimeException('AU_CONFIG');
    $all=get_option(self::OPTION,[]);if(!is_array($all))$all=[];
    $old=self::config($id);
    if($mode==='separate'){
      if(!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#D',$repo)||str_contains($repo,'..'))throw new \RuntimeException('AU_CONFIG');
      if($token===''&&($old['repository']??null)===$repo)$token=$old['token']??'';
      if($token!==''&&!preg_match('/^[A-Za-z0-9_]{20,300}$/D',$token))throw new \RuntimeException('AU_CONFIG');
      $all[$id]=['mode'=>$mode,'repository'=>$repo,'token'=>$token];
    }else{
      if($mode==='shared'&&!isset(ResourcePackages::binding($id)['repository']))throw new \RuntimeException('AU_SOURCE_MISSING');
      $all[$id]=['mode'=>$mode];
    }
    update_option(self::OPTION,$all,false);
  }
  public static function source(string $id): array {
    $c=self::config($id);
    $b=match($c['mode']??'off'){'shared'=>ResourcePackages::binding($id),'separate'=>$c,default=>[]};
    if(!isset($b['repository']))throw new \RuntimeException('AU_SOURCE_MISSING');
    return $b;
  }
  public static function validateDescriptor(mixed $d,string $id): array {
    if(!is_array($d)||($d['protocol']??null)!=='kornsw-spahost-update/1'||($d['appId']??null)!==$id
       ||!is_string($d['version']??null)||!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D',$d['version'])
       ||!is_string($d['asset']??null)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,100}\.zip$/D',$d['asset'])
       ||!is_int($d['bytes']??null)||$d['bytes']<1||$d['bytes']>self::MAX_BYTES
       ||!is_string($d['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$d['sha256']))throw new \RuntimeException('AU_DESCRIPTOR');
    return $d;
  }
  private static function headers(array $b,string $accept): array {
    $h=['Accept'=>$accept,'User-Agent'=>'KornSW-SpaHost','X-GitHub-Api-Version'=>'2022-11-28'];
    if(!empty($b['token']))$h['Authorization']='Bearer '.$b['token'];
    return $h;
  }
  private static function api(array $b,string $path): array {
    $r=wp_safe_remote_get('https://api.github.com/repos/'.$b['repository'].$path,['timeout'=>20,'redirection'=>0,'limit_response_size'=>1048576,'headers'=>self::headers($b,'application/vnd.github+json')]);
    if(is_wp_error($r))throw new \RuntimeException('AU_TRANSPORT');
    $status=(int)wp_remote_retrieve_response_code($r);
    if($status!==200)throw new \RuntimeException('AU_GITHUB_'.$status);
    $v=json_decode(wp_remote_retrieve_body($r),true);
    if(!is_array($v))throw new \RuntimeException('AU_RESPONSE');
    return $v;
  }
  /** API asset URLs only; follow one HTTPS GitHub-owned signed storage redirect without credentials. */
  private static function asset(array $b,int $id,int $limit,string $file): void {
    $url='https://api.github.com/repos/'.$b['repository'].'/releases/assets/'.$id;
    $args=['timeout'=>60,'redirection'=>0,'stream'=>true,'filename'=>$file,'limit_response_size'=>$limit+1,'headers'=>self::headers($b,'application/octet-stream')];
    $r=wp_safe_remote_get($url,$args);
    if(is_wp_error($r))throw new \RuntimeException('AU_TRANSPORT');
    $status=(int)wp_remote_retrieve_response_code($r);
    if(in_array($status,[301,302,303,307,308],true)){
      $next=(string)wp_remote_retrieve_header($r,'location');
      $u=parse_url($next);$host=strtolower($u['host']??'');
      if(($u['scheme']??'')!=='https'||isset($u['user'],$u['pass'])||isset($u['port'])||!in_array($host,['release-assets.githubusercontent.com','objects.githubusercontent.com','github-releases.githubusercontent.com'],true))throw new \RuntimeException('AU_REDIRECT');
      $args['headers']=['User-Agent'=>'KornSW-SpaHost','Accept'=>'application/octet-stream'];
      $r=wp_safe_remote_get($next,$args);
      if(is_wp_error($r))throw new \RuntimeException('AU_TRANSPORT');
      $status=(int)wp_remote_retrieve_response_code($r);
    }
    clearstatcache(true,$file);
    if($status!==200)throw new \RuntimeException('AU_GITHUB_'.$status);
    if(!is_file($file)||filesize($file)>$limit)throw new \RuntimeException('AU_SIZE');
  }
  private static function findAsset(array $release,string $name): array {
    foreach($release['assets']??[] as $a)if(($a['name']??null)===$name&&($a['state']??null)==='uploaded'&&is_int($a['id']??null)&&$a['id']>0)return $a;
    throw new \RuntimeException('AU_ASSET_MISSING');
  }
  public static function inspect(HostedApp $app): array {
    $b=self::source($app->id);
    // App-specific stable release pointer. Never use global latest: repositories may host unrelated assets.
    $release=self::api($b,'/releases/tags/spahost-'.$app->id.'-stable');
    if(!empty($release['draft'])||!empty($release['prerelease']))throw new \RuntimeException('AU_RELEASE');
    $a=self::findAsset($release,'spahost-update.json');
    $tmp=wp_tempnam('spahost-update.json');if(!$tmp)throw new \RuntimeException('AU_TEMP');
    try{
      self::asset($b,$a['id'],16384,$tmp);
      $d=self::validateDescriptor(json_decode((string)file_get_contents($tmp),true),$app->id);
      $zip=self::findAsset($release,$d['asset']);
      if(($zip['size']??null)!==$d['bytes'])throw new \RuntimeException('AU_SIZE');
      $d['assetId']=$zip['id'];
      $d['available']=version_compare($d['version'],$app->manifest?->version??'0','>');
      return $d;
    }finally{if(is_file($tmp))unlink($tmp);}
  }
  public static function install(HostedApp $app,AppInstaller $installer,AppDirectory $dir): array {
    $lock=fopen($dir->getPath().'/.update-'.$app->id.'.lock','c');
    if(!$lock)throw new \RuntimeException('AU_STORAGE');
    try{
      if(!flock($lock,LOCK_EX|LOCK_NB))throw new \RuntimeException('AU_BUSY');
      // Reread installed manifest under lock; reject stale concurrent requests.
      $raw=json_decode((string)file_get_contents($app->directory.'/app.json'),true);
      if(($raw['version']??null)!==$app->manifest?->version)throw new \RuntimeException('AU_STALE');
      $d=self::inspect($app);
      if(!$d['available'])return $d;
      $tmp=wp_tempnam($d['asset']);if(!$tmp)throw new \RuntimeException('AU_TEMP');
      try{
        self::asset(self::source($app->id),$d['assetId'],$d['bytes'],$tmp);
        if(filesize($tmp)!==$d['bytes']||hash_file('sha256',$tmp)!==$d['sha256'])throw new \RuntimeException('AU_HASH');
        $r=$installer->installFromZip($tmp,$d['asset'],true,$app->id,$d['version'],$app->manifest);
        if($r['errors'])throw new \RuntimeException('AU_INSTALL: '.implode(' ',$r['errors']));
        return $d;
      }finally{if(is_file($tmp))unlink($tmp);}
    }finally{flock($lock,LOCK_UN);fclose($lock);}
  }
}

<?php
declare(strict_types=1);

namespace KornSW\SpaHost\Apps;

use KornSW\SpaHost\Http\RequestPath;
use KornSW\SpaHost\Admin\ProtectionCheck;

/**
 * Immutable, explicitly declared static packages. A package identifies a private GitHub
 * repository via an admin-owned per-app source binding, never by a browser-supplied URL.
 * ZIP chunks are fetched on demand, verified, extracted and committed under a lock.
 */
final class ResourcePackages {
  public const OPTION = 'kornsw_spahost_resource_sources';
  public const MAX_TOTAL = 1073741824;
  public const MAX_CHUNK = 100000000;
  public const MAX_FILES = 3000;
  private const EXTENSIONS = ['json','bin','data','txt','csv','gmp','sty','scr','gxt','sdt','raw','wav','mp3','ogg','mmp','bik','tgx','png','jpg','jpeg','gif','webp','bmp','dat','ini','cfg','pal','fnt','map','tga','rep','gci','seq','dll','exe'];

  /** Normalized package map; pure, no network or filesystem. */
  public static function parse(mixed $value, array &$errors): array {
    if ($value === null || $value === []) return [];
    if (!is_array($value) || !array_is_list($value) || count($value) > 4) {
      $errors[] = 'resourcePackages must be an array of at most four packages.';
      return [];
    }
    $result=[]; $paths=[]; $total=0; $count=0;
    foreach ($value as $p) {
      if (!is_array($p)) { $errors[]='Invalid resource package.'; continue; }
      $id=$p['id']??null; $ref=$p['ref']??null; $mount=$p['mountPath']??null; $chunks=$p['chunks']??null;
      if (!is_string($id) || !preg_match(AppManifest::ID_PATTERN,$id) || isset($result[$id])
          || !is_string($ref) || !preg_match('/^[a-f0-9]{40}$/D',$ref)
          || !is_string($mount) || !preg_match('#^[a-z0-9][a-z0-9-]{0,63}/$#D',$mount)
          || str_starts_with($mount,'kornsw-') || in_array($mount,['licenses/'],true)
          || !is_array($chunks) || !array_is_list($chunks) || count($chunks)>256 || !$chunks) {
        $errors[]='Invalid resource package id, pinned commit, mount path or chunks.'; continue;
      }
      $out=['id'=>$id,'ref'=>$ref,'mountPath'=>$mount,'chunks'=>[]];
      foreach ($chunks as $chunk) {
        $asset=$chunk['asset']??null; $sha=$chunk['sha256']??null; $size=$chunk['bytes']??null; $files=$chunk['files']??null;
        if (!is_string($asset)||!preg_match('#^resource-packs/[a-z0-9-]+/[a-z0-9-]+\.zip$#D',$asset)
          || !is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha)
          || !is_int($size)||$size<1||$size>self::MAX_CHUNK
          || !is_array($files)||!array_is_list($files)||!$files) {
          $errors[]='Invalid resource chunk.'; continue;
        }
        $entry=['asset'=>$asset,'sha256'=>$sha,'bytes'=>$size,'files'=>[]]; $expanded=0;
        foreach ($files as $file) {
          $path=$file['path']??null; $hash=$file['sha256']??null; $bytes=$file['bytes']??null;
          if (!is_string($path)||strlen($path)>220||RequestPath::normalize($path)!==$path
              || !preg_match('#^[a-zA-Z0-9_-][a-zA-Z0-9_ .-]*(/[a-zA-Z0-9_-][a-zA-Z0-9_ .-]*)*$#D',$path)
              || !self::allowed($path)||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
              || !is_int($bytes)||$bytes<0||$bytes>self::MAX_CHUNK
              || isset($paths[strtolower($mount.$path)])) {
            $errors[]='Invalid or duplicate resource file.'; continue;
          }
          $paths[strtolower($mount.$path)]=true; $total+=$bytes; $expanded+=$bytes; $count++;
          $entry['files'][$path]=['sha256'=>$hash,'bytes'=>$bytes];
        }
        if ($expanded>self::MAX_CHUNK) $errors[]='Expanded resource chunk exceeds limit.';
        $out['chunks'][]=$entry;
      }
      $result[$id]=$out;
    }
    if ($total>self::MAX_TOTAL||$count>self::MAX_FILES) $errors[]='Resource package exceeds 1 GiB or 3000 files.';
    return $result;
  }

  private static function allowed(string $path): bool {
    // Strict data-only types; no executable code, HTML or script-capable resources.
    $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));
    return in_array($ext,self::EXTENSIONS,true)&&!in_array($ext,['dll','exe'],true);
  }

  public static function inventory(HostedApp $app): array {
    $out=[];
    foreach ($app->manifest?->resourcePackages??[] as $p) {
      foreach ($p['chunks'] as $c) foreach ($c['files'] as $path=>$f) {
        $full=$p['mountPath'].$path;
        if (file_exists($app->directory.'/'.$full)) throw new \RuntimeException('Resource package collides with local file.');
        $out[$full]=$f['sha256'];
      }
    }
    return $out;
  }

  public static function binding(string $appId): array {
    $all=get_option(self::OPTION,[]);
    $b=is_array($all)?($all[$appId]??[]):[];
    return is_array($b)?$b:[];
  }

  public static function saveBinding(string $appId,string $repository,string $token,bool $clear): void {
    if (!preg_match(AppManifest::ID_PATTERN,$appId)) throw new \RuntimeException('Invalid app id.');
    $all=get_option(self::OPTION,[]); if(!is_array($all)) $all=[];
    if ($clear) { unset($all[$appId]); update_option(self::OPTION,$all,false); return; }
    if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#D',$repository) || str_contains($repository,'..')) throw new \RuntimeException('Enter owner/repository.');
    $old=$all[$appId]??[];
    if ($token==='' && ($old['repository']??null)===$repository) $token=(string)($old['token']??'');
    if ($token!==''&&!preg_match('/^[A-Za-z0-9_]{20,300}$/D',$token)) throw new \RuntimeException('Enter a repository-scoped read-only GitHub token.');
    $all[$appId]=['repository'=>$repository,'token'=>$token];
    update_option(self::OPTION,$all,false);
  }

  /** Is a path declared by a package? No implicit fallback or arbitrary URL. */
  public static function locate(HostedApp $app,string $path): ?array {
    foreach ($app->manifest?->resourcePackages??[] as $p) {
      if (!str_starts_with($path,$p['mountPath'])) continue;
      $relative=substr($path,strlen($p['mountPath']));
      foreach ($p['chunks'] as $c) if(isset($c['files'][$relative])) return [$p,$c,$relative];
    }
    return null;
  }

  public static function isMounted(HostedApp $app,string $path): bool {
    foreach ($app->manifest?->resourcePackages??[] as $p) if(str_starts_with($path,$p['mountPath'])) return true;
    return false;
  }

  /** A verified resource file under the protected application parent. */
  public static function resolve(HostedApp $app,array $found): string {
    [$p,$c,$path]=$found;
    if ($app->access==='public') throw new \RuntimeException('Private resource packages require non-public access.');
    $directory=new AppDirectory();
    $binding=self::binding($app->id);
    if (!isset($binding['repository'])||empty($binding['token'])) throw new \RuntimeException('Resource source not configured by administrator.');
    $protection=(new ProtectionCheck($directory))->getResult(false);
    if (!in_array($protection['status'],[ProtectionCheck::STATUS_PROTECTED,ProtectionCheck::STATUS_OUTSIDE_WEBROOT],true)) {
      throw new \RuntimeException('Application storage is not confirmed protected.');
    }
    $base=self::cacheBase($app,$p,$c);
    if (!wp_mkdir_p(dirname($base))) throw new \RuntimeException('Cannot create resource cache.');
    $lock=fopen($base.'.lock','c');
    if (!$lock) throw new \RuntimeException('Resource cache unavailable.');
    try {
      // Never wait behind a stalled PHP download indefinitely.
      $deadline=microtime(true)+20;
      while (!flock($lock,LOCK_EX|LOCK_NB)) {
        if(microtime(true)>$deadline) throw new \RuntimeException('Resource download in progress; retry.');
        usleep(100000);
      }
      if (!is_file($base.'/.complete')) self::prepare($base,$c,$p['ref'],$binding);
      $target=realpath($base.'/'.$path); $root=realpath($base);
      if (!$target||!$root||!str_starts_with($target,$root.DIRECTORY_SEPARATOR)||!is_file($target)||filesize($target)!==$c['files'][$path]['bytes'])
        throw new \RuntimeException('Resource cache incomplete.');
      return $target;
    } finally { flock($lock,LOCK_UN); fclose($lock); }
  }

  public static function errorCode(\Throwable $e): string {
    $message=$e->getMessage();
    if (preg_match('/^RP_[A-Z_]+(?:_[0-9]+)?$/D',$message)) return $message;
    return match ($message) {
      'Private resource packages require non-public access.' => 'RP_PUBLIC_ACCESS',
      'Resource source not configured by administrator.' => 'RP_SOURCE_MISSING',
      'Application storage is not confirmed protected.' => 'RP_STORAGE_UNPROTECTED',
      'Cannot create resource cache.', 'Resource cache unavailable.', 'Cannot stage resources.', 'Cannot create resource directory.', 'Cannot write resource.', 'Cannot activate resource chunk.' => 'RP_STORAGE_WRITE',
      'Resource download in progress; retry.' => 'RP_BUSY',
      'Resource cache incomplete.' => 'RP_CACHE_INCOMPLETE',
      'PHP ZIP extension required.' => 'RP_ZIP_MISSING',
      'Resource archive checksum or size mismatch.' => 'RP_ARCHIVE_HASH',
      'Invalid resource ZIP.', 'Unexpected resource ZIP entries.', 'Undeclared, duplicate or wrong-sized resource.', 'Cannot read resource.' => 'RP_ARCHIVE_INVALID',
      'Extracted resource checksum mismatch.' => 'RP_FILE_HASH',
      default => 'RP_INTERNAL',
    };
  }

  public static function githubStatusCode(int $status): string {
    return match ($status) {
      401 => 'RP_GITHUB_401', 403 => 'RP_GITHUB_403', 404 => 'RP_GITHUB_404',
      429 => 'RP_GITHUB_429', default => 'RP_GITHUB_HTTP',
    };
  }

  public static function cacheBase(HostedApp $app,array $package,array $chunk): string {
    return (new AppDirectory())->getPath().'/.resource-cache/'.$app->id.'/'.$package['id'].'/'.$chunk['sha256'];
  }

  public static function cacheState(string $base,array $chunk): string {
    if (!is_file($base.'/.complete')) return 'missing';
    if (trim((string)file_get_contents($base.'/.complete'))!==$chunk['sha256']) return 'incomplete';
    foreach ($chunk['files'] as $path=>$file) {
      if (!is_file($base.'/'.$path)||filesize($base.'/'.$path)!==$file['bytes']) return 'incomplete';
    }
    return 'ready';
  }

  private static function prepare(string $base,array $chunk,string $ref,array $binding): void {
    if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('PHP ZIP extension required.');
    $stage=$base.'.stage-'.bin2hex(random_bytes(6));
    if (!wp_mkdir_p($stage)) throw new \RuntimeException('Cannot stage resources.');
    $zipFile=$stage.'/.download';
    $zip=new \ZipArchive(); $opened=false;
    try {
      $url='https://api.github.com/repos/'.$binding['repository'].'/contents/'.implode('/',array_map('rawurlencode',explode('/',$chunk['asset']))).'?ref='.$ref;
      $res=wp_safe_remote_get($url,[
        'timeout'=>60,'redirection'=>0,'stream'=>true,'filename'=>$zipFile,
        'limit_response_size'=>$chunk['bytes']+1,
        'headers'=>['Authorization'=>'Bearer '.$binding['token'],'Accept'=>'application/vnd.github.raw+json','X-GitHub-Api-Version'=>'2022-11-28','User-Agent'=>'KornSW-SpaHost'],
      ]);
      if(is_wp_error($res)) throw new \RuntimeException('RP_GITHUB_TRANSPORT');
      $status=(int)wp_remote_retrieve_response_code($res);
      if($status!==200) throw new \RuntimeException(self::githubStatusCode($status));
      if(filesize($zipFile)!==$chunk['bytes']||hash_file('sha256',$zipFile)!==$chunk['sha256'])
        throw new \RuntimeException('Resource archive checksum or size mismatch.');
      if($zip->open($zipFile,\ZipArchive::RDONLY)!==true) throw new \RuntimeException('Invalid resource ZIP.');
      $opened=true;
      if($zip->numFiles!==count($chunk['files'])) throw new \RuntimeException('Unexpected resource ZIP entries.');
      $seen=[];
      for($i=0;$i<$zip->numFiles;$i++){
        $stat=$zip->statIndex($i); $name=$stat['name']??'';
        if(!isset($chunk['files'][$name])||isset($seen[$name])||($stat['size']??-1)!==$chunk['files'][$name]['bytes'])
          throw new \RuntimeException('Undeclared, duplicate or wrong-sized resource.');
        $seen[$name]=true; $target=$stage.'/'.$name;
        if(!wp_mkdir_p(dirname($target)))throw new \RuntimeException('Cannot create resource directory.');
        $in=$zip->getStream($name); if(!$in)throw new \RuntimeException('Cannot read resource.');
        $out=fopen($target,'xb'); if(!$out){fclose($in);throw new \RuntimeException('Cannot write resource.');}
        try{$n=stream_copy_to_stream($in,$out,$chunk['files'][$name]['bytes']+1);}finally{fclose($in);fclose($out);}
        if($n!==$chunk['files'][$name]['bytes']||hash_file('sha256',$target)!==$chunk['files'][$name]['sha256'])
          throw new \RuntimeException('Extracted resource checksum mismatch.');
      }
      $zip->close();$opened=false;unlink($zipFile);
      if(file_put_contents($stage.'/.complete',$chunk['sha256'])===false||!rename($stage,$base))throw new \RuntimeException('Cannot activate resource chunk.');
    } finally {
      if($opened)$zip->close();
      if(is_dir($stage)){
        $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($stage,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $item){if($item->isDir()&&!$item->isLink())rmdir($item->getPathname());else unlink($item->getPathname());}
        rmdir($stage);
      }
    }
  }
}

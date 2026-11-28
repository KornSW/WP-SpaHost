<?php
declare(strict_types=1);

use KornSW\SpaHost\Http\OfflineDelivery;

TestRun::check(OfflineDelivery::isReserved(OfflineDelivery::HOST_CONFIG), 'session configuration reserved');
TestRun::check(OfflineDelivery::isReserved(OfflineDelivery::WORKER), 'worker reserved');
TestRun::check(!OfflineDelivery::isReserved('assets/app.js'), 'normal asset not reserved');
$directory = sys_get_temp_dir() . '/spahost-offline-' . bin2hex(random_bytes(8));
mkdir($directory);
mkdir($directory . '/licenses');
try {
  file_put_contents($directory . '/index.html', '<html></html>');
  file_put_contents($directory . '/app.json', '{}');
  file_put_contents($directory . '/app.js', 'first');
  file_put_contents($directory . '/licenses/welcome.blicense', 'public signed artifact');
  file_put_contents($directory . '/kornsw-host-session.json', 'never cache');
  file_put_contents($directory . '/private.php', '<?php');
  $files = OfflineDelivery::inventory($directory);
  TestRun::equals(['app.js' => hash('sha256', 'first'), 'licenses/welcome.blicense' => hash('sha256', 'public signed artifact')], $files, 'only allowed resources, no HTML/session/server code');
  file_put_contents($directory . '/app.js', 'second');
  TestRun::check($files !== OfflineDelivery::inventory($directory), 'content change changes inventory');
} finally {
  unlink($directory . '/licenses/welcome.blicense');
  rmdir($directory . '/licenses');
  foreach (glob($directory . '/*') as $file) unlink($file);
  rmdir($directory);
}

TestRun::check(OfflineDelivery::isReserved(OfflineDelivery::ACCESS), 'access probe must never be included as static package asset');


$manifest = \KornSW\SpaHost\Apps\AppManifest::parse(['access'=>'member'], 'test', $errors);
$make = static fn(bool $enabled, bool $offline, array $errors = []) => new \KornSW\SpaHost\Apps\HostedApp('test', sys_get_temp_dir(), $manifest, $errors, $enabled, 'member', [], null, 'listed', $offline);
TestRun::equals('allowed', OfflineDelivery::accessState($make(true,true), static fn()=>true), 'authorized member offline');
TestRun::equals('denied', OfflineDelivery::accessState($make(true,true), static fn()=>false), 'member permission denial is soft');
TestRun::equals('retired', OfflineDelivery::accessState($make(true,false), static fn()=>true), 'admin opt-out retires');
TestRun::equals('retired', OfflineDelivery::accessState($make(false,true), static fn()=>true), 'disabled app retires');
TestRun::equals('retired', OfflineDelivery::accessState(null, static fn()=>true), 'deleted app retires');
TestRun::equals('unknown', OfflineDelivery::accessState($make(true,true,['invalid']), static fn()=>true), 'invalid app configuration is not permanent revoke');

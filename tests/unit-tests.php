<?php

declare(strict_types=1);

use KornSW\SpaHost\Apps\AppManifest;
use KornSW\SpaHost\Apps\PackageLayout;
use KornSW\SpaHost\HostContract\EndpointMappings;
use KornSW\SpaHost\HostContract\SettingKeyPolicy;
use KornSW\SpaHost\Http\AppRouter;
use KornSW\SpaHost\Http\HtmlInjector;
use KornSW\SpaHost\Http\MimeTypes;
use KornSW\SpaHost\Http\PwaManifestBuilder;
use KornSW\SpaHost\Http\RequestPath;
use KornSW\SpaHost\Security\AccessPolicy;

// ---------------------------------------------------------------- RequestPath

TestRun::equals('', RequestPath::normalize(''), 'empty path = app root');
TestRun::equals('assets/app.js', RequestPath::normalize('assets//./app.js'), 'path is normalized');
TestRun::equals('assets/app.js', RequestPath::normalize('assets\\app.js'), 'backslashes are normalized');
TestRun::equals(null, RequestPath::normalize('../wp-config.php'), 'parent segment rejected');
TestRun::equals(null, RequestPath::normalize('a/../../b.js'), 'nested parent segment rejected');
TestRun::equals(null, RequestPath::normalize('/etc/passwd'), 'absolute path rejected');
TestRun::equals(null, RequestPath::normalize('C:/x.js'), 'drive letter rejected');
TestRun::equals(null, RequestPath::normalize('.htaccess'), 'hidden file rejected');
TestRun::equals(null, RequestPath::normalize('.git/config'), 'hidden folder rejected');
TestRun::equals(null, RequestPath::normalize('api/x.php'), 'php rejected');
TestRun::equals(null, RequestPath::normalize('x.PHTML'), 'phtml rejected (case-insensitive)');
TestRun::equals(null, RequestPath::normalize('web.config'), 'web.config rejected');
TestRun::equals(null, RequestPath::normalize("a\0.js"), 'NUL rejected');
TestRun::equals('assets/my file.js', RequestPath::fromUrlPath('assets/my%20file.js'), 'URL decoding');
TestRun::equals(null, RequestPath::fromUrlPath('%2e%2e/x.js'), 'encoded parent segment rejected');
TestRun::check(RequestPath::hasFileExtension('assets/app.js'), 'extension detected');
TestRun::check(!RequestPath::hasFileExtension('settings/profile'), 'deep link without extension');

// ---------------------------------------------------------------- AppManifest

$errors = [];
$manifest = AppManifest::parse([], 'demo', $errors);
TestRun::check($manifest !== null, 'empty app.json uses defaults', $errors);
if ($manifest !== null) {
  TestRun::equals('demo', $manifest->name, 'default name = folder');
  TestRun::equals('index.html', $manifest->entry, 'default entry');
  TestRun::equals('member', $manifest->access, 'default access = member (safe)');
  TestRun::equals('listed', $manifest->catalog, 'default catalog');
  TestRun::check($manifest->spaFallback && $manifest->hostContract, 'default spaFallback + hostContract');
  TestRun::equals(false, $manifest->pwa['enabled'], 'no pwa by default');
}

$manifest = AppManifest::parse([
  'id' => 'bg-boerse',
  'name' => 'Börsen-Abenteuer',
  'access' => 'public',
  'icon' => 'icon-256.png',
  'pwa' => ['themeColor' => '#1d3f8f', 'icons' => [['src' => 'icon-256.png', 'sizes' => '256x256', 'type' => 'image/png']]],
], 'bg-boerse', $errors);
TestRun::check($manifest !== null, 'full manifest valid', $errors);
if ($manifest !== null) {
  TestRun::equals(true, $manifest->pwa['enabled'], 'pwa enabled when block exists');
  TestRun::equals('Börsen-Aben', mb_substr($manifest->pwa['shortName'], 0, 11), 'short name derived');
  TestRun::equals(1, count($manifest->pwa['icons']), 'icon kept');
}

TestRun::equals(null, AppManifest::parse(['id' => 'other'], 'demo', $errors), 'id must equal folder');
TestRun::equals(null, AppManifest::parse(['access' => 'everyone'], 'demo', $errors), 'unknown access rejected');
TestRun::equals(null, AppManifest::parse(['entry' => '../index.html'], 'demo', $errors), 'entry outside rejected');
TestRun::equals(null, AppManifest::parse(['entry' => 'main.js'], 'demo', $errors), 'entry must be html');
TestRun::equals(null, AppManifest::parse([], 'Demo_App', $errors), 'invalid folder name rejected');
TestRun::equals(null, AppManifest::parse(['spaFallback' => 'yes'], 'demo', $errors), 'bool type checked');
TestRun::equals(null, AppManifest::parse(['pwa' => ['themeColor' => 'blue']], 'demo', $errors), 'color format checked');
TestRun::equals(null, AppManifest::parse(['a', 'b'], 'demo', $errors), 'JSON array rejected');
TestRun::equals(null, AppManifest::parse(['schemaVersion' => 2], 'demo', $errors), 'unknown schema version rejected');

// ---------------------------------------------------------------- AccessPolicy

$noCaps = static fn (string $capability): bool => false;
$adminCaps = static fn (string $capability): bool => true;
$readCap = static fn (string $capability): bool => $capability === 'read';
TestRun::equals(AccessPolicy::ALLOW, AccessPolicy::decide('public', [], null, false, [], $noCaps), 'public anonymous');
TestRun::equals(AccessPolicy::LOGIN_REQUIRED, AccessPolicy::decide('member', [], null, false, [], $noCaps), 'member anonymous -> login');
TestRun::equals(AccessPolicy::ALLOW, AccessPolicy::decide('member', [], null, true, ['subscriber'], $noCaps), 'member logged in');
TestRun::equals(AccessPolicy::ALLOW, AccessPolicy::decide('restricted', ['teacher'], null, true, ['teacher'], $noCaps), 'restricted role');
TestRun::equals(AccessPolicy::FORBIDDEN, AccessPolicy::decide('restricted', ['teacher'], null, true, ['subscriber'], $noCaps), 'restricted other role');
TestRun::equals(AccessPolicy::ALLOW, AccessPolicy::decide('restricted', [], 'read', true, [], $readCap), 'restricted capability');
TestRun::equals(AccessPolicy::FORBIDDEN, AccessPolicy::decide('restricted', [], null, true, ['subscriber'], $readCap), 'restricted unconfigured = admins only');
TestRun::equals(AccessPolicy::ALLOW, AccessPolicy::decide('restricted', [], null, true, ['administrator'], $adminCaps), 'admin passes restricted');
TestRun::equals(AccessPolicy::FORBIDDEN, AccessPolicy::decide('admin', [], null, true, ['editor'], $readCap), 'admin level forbidden for editor');
TestRun::equals(AccessPolicy::LOGIN_REQUIRED, AccessPolicy::decide('admin', [], null, false, [], $noCaps), 'admin level anonymous -> login');
TestRun::equals(AccessPolicy::FORBIDDEN, AccessPolicy::decide('bogus', [], null, true, [], $readCap), 'unknown level forbidden');

// ---------------------------------------------------------------- SettingKeyPolicy

TestRun::equals(null, SettingKeyPolicy::validateKey('demo.theme', 'demo'), 'own namespace');
TestRun::equals(null, SettingKeyPolicy::validateKey('global.theme', 'demo'), 'global namespace');
TestRun::equals(null, SettingKeyPolicy::validateKey('shared.team.color', 'demo'), 'shared namespace');
TestRun::check(SettingKeyPolicy::validateKey('other.theme', 'demo') !== null, 'foreign namespace rejected');
TestRun::check(SettingKeyPolicy::validateKey('demo', 'demo') !== null, 'namespace without name rejected');
TestRun::check(SettingKeyPolicy::validateKey('demo..x', 'demo') !== null, 'empty segment rejected');
TestRun::check(SettingKeyPolicy::validateKey('demo.a b', 'demo') !== null, 'space rejected');
TestRun::equals(null, SettingKeyPolicy::validateValueJson('"dark"'), 'json string ok');
TestRun::equals(null, SettingKeyPolicy::validateValueJson('null'), 'json null ok');
TestRun::check(SettingKeyPolicy::validateValueJson('dark') !== null, 'invalid json rejected');
TestRun::check(SettingKeyPolicy::validateValueJson(str_repeat('1', SettingKeyPolicy::MAX_VALUE_BYTES + 1)) !== null, 'too large rejected');
TestRun::equals(
  ['demo.a' => '1', 'demo.b' => '2'],
  SettingKeyPolicy::filterVisible(['demo.b' => '2', 'other.a' => '3', 'demo.a' => '1', 'global.x' => '4'], 'demo', 'demo.'),
  'prefix filter, sorted, foreign hidden'
);
TestRun::equals(3, count(SettingKeyPolicy::filterVisible(['demo.b' => '2', 'other.a' => '3', 'demo.a' => '1', 'global.x' => '4'], 'demo', '')), 'empty prefix = all permitted');

// ---------------------------------------------------------------- EndpointMappings

$errors = [];
$mappings = EndpointMappings::parse('[{"endpointType":"ujmw:A.B.Service","address":"/ujmw/api/","transport":"ujmw-queue","apps":["demo"]},{"endpointType":"ujmw:A.B.Service","address":"https://x.example/api/"}]', $errors);
TestRun::equals([], $errors, 'mappings parse');
TestRun::equals(2, count($mappings), 'two mappings');
$resolution = EndpointMappings::resolve($mappings, 'demo', 'ujmw:A.B.Service', '/', 'delegate');
TestRun::equals('resolved', $resolution['status'], 'resolved for demo');
TestRun::equals(2, count($resolution['endpoints']), 'ordered endpoints');
TestRun::equals('ujmw-queue', $resolution['endpoints'][0]['transport'], 'first = queue');
$resolution = EndpointMappings::resolve($mappings, 'other', 'ujmw:A.B.Service', '/', 'delegate');
TestRun::equals(1, count($resolution['endpoints']), 'app filter');
TestRun::equals('delegate', EndpointMappings::resolve($mappings, 'demo', 'ujmw:X', '/', 'delegate')['status'], 'unresolved delegate');
TestRun::equals('notFound', EndpointMappings::resolve($mappings, 'demo', 'ujmw:X', '/', 'notFound')['status'], 'unresolved notFound');
EndpointMappings::parse('{"a":1}', $errors);
TestRun::check(count($errors) > 0, 'object rejected');
EndpointMappings::parse('[{"endpointType":"x"}]', $errors);
TestRun::check(count($errors) > 0, 'address required');
TestRun::equals([], EndpointMappings::parse('  ', $errors), 'empty = no mappings');

// ---------------------------------------------------------------- HtmlInjector

$html = "<!doctype html>\n<html lang=\"de\">\n  <head>\n    <meta charset=\"UTF-8\" />\n    <script defer src=\"./app.js\"></script>\n  </head><body></body></html>";
$injected = HtmlInjector::injectIntoHead($html, '<script>HOST</script>');
TestRun::check(strpos($injected, '<script>HOST</script>') < strpos($injected, './app.js'), 'host script before app script');
TestRun::check(str_starts_with($injected, '<!doctype html>'), 'doctype stays first');
TestRun::equals("<html>\n<head>\nX</head></html>", HtmlInjector::injectIntoHead('<html></html>', 'X'), 'head created');
TestRun::equals("<!doctype html>\nX<p>", HtmlInjector::injectIntoHead('<!doctype html><p>', 'X'), 'after doctype');
TestRun::check(HtmlInjector::hasLinkRel('<link rel="manifest" href="m.json">', 'manifest'), 'manifest link detected');
TestRun::check(!HtmlInjector::hasLinkRel('<link rel="icon" href="x.png">', 'manifest'), 'no manifest link');
TestRun::check(HtmlInjector::hasLinkRel('<link rel="apple-touch-icon" href="./icon-256.png" />', 'apple-touch-icon'), 'apple icon detected');
TestRun::check(HtmlInjector::hasMetaName('<meta name="theme-color" content="#1d3f8f" />', 'theme-color'), 'meta detected');
TestRun::check(!HtmlInjector::hasMetaName('<meta name="apple-mobile-web-app-capable" content="yes">', 'mobile-web-app-capable'), 'meta name exact');

// ---------------------------------------------------------------- MimeTypes

TestRun::equals('text/javascript; charset=utf-8', MimeTypes::forFileName('app.js'), 'js');
TestRun::equals('font/woff2', MimeTypes::forFileName('assets/f.WOFF2'), 'woff2 case-insensitive');
TestRun::equals('application/manifest+json; charset=utf-8', MimeTypes::forFileName('manifest.webmanifest'), 'webmanifest');
TestRun::equals('application/octet-stream', MimeTypes::forFileName('x.unknown'), 'unknown');
TestRun::check(MimeTypes::isHtml('index.HTML'), 'html detected');

// ---------------------------------------------------------------- AppRouter::matchRoute

TestRun::equals(['appId' => 'bg-boerse', 'rest' => ''], AppRouter::matchRoute('/apps/bg-boerse/', '/', 'apps'), 'root with slash');
TestRun::equals(['appId' => 'bg-boerse', 'rest' => null], AppRouter::matchRoute('/apps/bg-boerse?x=1', '/', 'apps'), 'no trailing slash');
TestRun::equals(['appId' => 'bg-boerse', 'rest' => 'assets/a.js'], AppRouter::matchRoute('/apps/bg-boerse/assets/a.js?v=2', '/', 'apps'), 'asset with query');
TestRun::equals(['appId' => 'x', 'rest' => 'y'], AppRouter::matchRoute('/blog/spa/apps/x/y', '/blog/', 'spa/apps'), 'sub-folder install + nested base');
TestRun::equals(null, AppRouter::matchRoute('/apps/', '/', 'apps'), 'no app id');
TestRun::equals(null, AppRouter::matchRoute('/apps/Bad_Id/', '/', 'apps'), 'invalid id');
TestRun::equals(null, AppRouter::matchRoute('/appsx/a/', '/', 'apps'), 'other prefix');
TestRun::equals(null, AppRouter::matchRoute('/blog/apps/a/', '/', 'apps'), 'other path');

// ---------------------------------------------------------------- PwaManifestBuilder

$manifest = AppManifest::parse(['name' => 'Demo App', 'description' => 'D', 'pwa' => ['themeColor' => '#112233', 'icons' => [['src' => './img/i.png', 'sizes' => '192x192']]]], 'demo', $errors);
$pwa = PwaManifestBuilder::build($manifest, '/apps/demo/', 'de-DE');
TestRun::equals('/apps/demo/', $pwa['start_url'], 'start_url = app base');
TestRun::equals('/apps/demo/', $pwa['scope'], 'scope = app base');
TestRun::equals('/apps/demo/', $pwa['id'], 'id = app base');
TestRun::equals('/apps/demo/img/i.png', $pwa['icons'][0]['src'], 'icon absolute');
TestRun::equals('#112233', $pwa['theme_color'], 'theme color');
TestRun::equals('de-DE', $pwa['lang'], 'lang');

// ---------------------------------------------------------------- PackageLayout

$layout = PackageLayout::analyze(['app.json', 'index.html', 'assets/', 'assets/a.js'], $errors);
TestRun::equals('', $layout['root'] ?? 'x', 'root layout');
TestRun::equals(['app.json' => 'app.json', 'index.html' => 'index.html', 'assets/a.js' => 'assets/a.js'], $layout['files'] ?? null, 'files mapped');
$layout = PackageLayout::analyze(['bg-boerse/', 'bg-boerse/app.json', 'bg-boerse/index.html', '__MACOSX/bg-boerse/._x'], $errors);
TestRun::equals('bg-boerse/', $layout['root'] ?? null, 'single folder layout, macOS metadata ignored');
$layout = PackageLayout::analyze(['bg-boerse\\app.json', 'bg-boerse\\assets\\a.js'], $errors);
TestRun::equals('assets/a.js', $layout['files']['bg-boerse\\assets\\a.js'] ?? null, 'windows backslashes');
TestRun::equals(null, PackageLayout::analyze(['index.html'], $errors), 'missing app.json');
TestRun::equals(null, PackageLayout::analyze(['a/app.json', 'b/x.js'], $errors), 'two top-level folders');
TestRun::equals(null, PackageLayout::analyze(['app.json', 'api.php'], $errors), 'php rejected');
TestRun::equals(null, PackageLayout::analyze(['app.json', '../evil.js'], $errors), 'zip slip rejected');
TestRun::equals(null, PackageLayout::analyze(['app.json', '.htaccess'], $errors), 'htaccess rejected');


 // PWA raster icon compatibility: old demo installations need no reinstall.
 if (!defined('KORNSW_SPAHOST_DIR')) {
   define('KORNSW_SPAHOST_DIR', __DIR__ . '/../kornsw-spahost/');
 }
 foreach (['kornsw-pocket-blocks','kornsw-code-breaker','kornsw-jule'] as $demoId) {
   $directory = KORNSW_SPAHOST_DIR . 'assets/demos/' . $demoId;
   $raw = json_decode(file_get_contents($directory . '/app.json'), true);
   unset($raw['pwa']['appleTouchIcon']);
   $raw['pwa']['icons'] = [['src'=>'icon.svg','sizes'=>'any','type'=>'image/svg+xml']];
   $legacyManifest = AppManifest::parse($raw, $demoId, $errors);
   $legacyApp = new \KornSW\SpaHost\Apps\HostedApp($demoId, $directory, $legacyManifest, [], true, 'public', [], null, 'listed');
   TestRun::equals('icon-180.png', \KornSW\SpaHost\Http\PwaIcons::appleTouchIcon($legacyApp), 'legacy demo Apple PNG: ' . $demoId);
   $built = PwaManifestBuilder::buildForApp($legacyApp, '/blog/apps/' . $demoId . '/', 'de');
   foreach ([180,192,512] as $size) {
     $path = "icon-$size.png";
     $file = \KornSW\SpaHost\Http\PwaIcons::bundledFile($legacyApp, $path);
     TestRun::check($file !== null && getimagesize($file)[0] === $size && getimagesize($file)[1] === $size, 'real PNG dimensions: ' . $demoId . '/' . $path);
     TestRun::check(in_array('/blog/apps/' . $demoId . '/' . $path, array_column($built['icons'], 'src'), true), 'app scoped icon URL: ' . $path);
   }
 }
 // Bundled demo packages contain every file the entry HTML references (multi-file demos such as Jule).
 foreach (['kornsw-pocket-blocks','kornsw-code-breaker','kornsw-jule'] as $demoId) {
   $directory = KORNSW_SPAHOST_DIR . 'assets/demos/' . $demoId;
   $files = \KornSW\SpaHost\Apps\BundledDemos::files($directory);
   TestRun::check(in_array('app.json', $files, true) && in_array('index.html', $files, true), 'demo package complete: ' . $demoId);
   preg_match_all('#(?:src|href)="\./([^"]+)"#', (string)file_get_contents($directory . '/index.html'), $refs);
   foreach ($refs[1] as $ref) {
     TestRun::check(in_array($ref, $files, true), 'demo package contains referenced file: ' . $demoId . '/' . $ref);
   }
   TestRun::check(PackageLayout::analyze($files, $errors) !== null, 'demo package layout valid: ' . $demoId);
 }
 TestRun::check(in_array('jule-engine.js', \KornSW\SpaHost\Apps\BundledDemos::files(KORNSW_SPAHOST_DIR . 'assets/demos/kornsw-jule'), true), 'Jule engine is packaged');
 // Bundled demo update detection: install, update (newer bundled), repair (same version, files differ), never downgrade.
 $BD = \KornSW\SpaHost\Apps\BundledDemos::class;
 $demoSource = $BD::sourceDirectory('kornsw-jule');
 $installed = sys_get_temp_dir() . '/kornsw-demo-test-' . bin2hex(random_bytes(4));
 TestRun::equals($BD::STATUS_NOT_INSTALLED, $BD::compare($demoSource, $installed)['status'], 'demo not installed');
 mkdir($installed);
 foreach ($BD::files($demoSource) as $relative) {
   copy($demoSource . '/' . $relative, $installed . '/' . $relative);
 }
 TestRun::equals($BD::STATUS_CURRENT, $BD::compare($demoSource, $installed)['status'], 'demo up to date');
 unlink($installed . '/jule-engine.js');
 $state = $BD::compare($demoSource, $installed);
 TestRun::equals($BD::STATUS_REPAIR, $state['status'], 'same version, missing file -> repair');
 TestRun::equals(['jule-engine.js'], $state['changedFiles'], 'missing file reported');
 $manifest = json_decode((string)file_get_contents($installed . '/app.json'), true);
 $manifest['version'] = '0.1.0';
 file_put_contents($installed . '/app.json', json_encode($manifest));
 TestRun::equals($BD::STATUS_UPDATE, $BD::compare($demoSource, $installed)['status'], 'older installed version -> update');
 TestRun::check($BD::canReplace($BD::STATUS_UPDATE) && $BD::canReplace($BD::STATUS_REPAIR) && !$BD::canReplace($BD::STATUS_CURRENT) && !$BD::canReplace($BD::STATUS_NEWER), 'replace only for update/repair');
 $manifest['version'] = '99.0.0';
 file_put_contents($installed . '/app.json', json_encode($manifest));
 TestRun::equals($BD::STATUS_NEWER, $BD::compare($demoSource, $installed)['status'], 'newer installed copy is never downgraded');
 foreach ($BD::files($installed) as $relative) {
   unlink($installed . '/' . $relative);
 }
 rmdir($installed);
 foreach (array_keys($BD::DEMOS) as $demoId) {
   TestRun::check($BD::version($BD::sourceDirectory($demoId)) !== null, 'bundled demo has a version: ' . $demoId);
 }
 TestRun::equals('/blog/apps/demo/my%20icons/a.png', \KornSW\SpaHost\Http\PwaIcons::pathUrl('/blog/apps/demo/', 'my icons/a.png'), 'encoded scoped icon path');

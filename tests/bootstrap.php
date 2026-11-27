<?php

declare(strict_types=1);

// Minimal environment for the standalone tests of the WordPress-free classes (no WordPress needed).

define('ABSPATH', __DIR__ . '/');

spl_autoload_register(function (string $className): void {
  $namespacePrefix = 'KornSW\\SpaHost\\';
  if (strncmp($className, $namespacePrefix, strlen($namespacePrefix)) !== 0) {
    return;
  }
  $fileName = __DIR__ . '/../kornsw-spahost/src/' . str_replace('\\', '/', substr($className, strlen($namespacePrefix))) . '.php';
  if (is_readable($fileName)) {
    require_once $fileName;
  }
});

/**
 * Tiny assertion helper: counts results and prints failures.
 */
final class TestRun {

  private static int $passed = 0;

  private static int $failed = 0;

  public static function check(bool $condition, string $description, mixed $detail = null): void {
    if ($condition) {
      self::$passed++;
      return;
    }
    self::$failed++;
    echo 'FAIL ' . $description;
    if ($detail !== null) {
      echo '  -> ' . var_export($detail, true);
    }
    echo "\n";
  }

  public static function equals(mixed $expected, mixed $actual, string $description): void {
    self::check($expected === $actual, $description, ['expected' => $expected, 'actual' => $actual]);
  }

  public static function finish(): int {
    echo self::$passed . ' passed, ' . self::$failed . " failed\n";
    if (self::$failed > 0) {
      return 1;
    }
    return 0;
  }

}

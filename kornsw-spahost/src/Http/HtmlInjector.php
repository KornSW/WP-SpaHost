<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

/**
 * Inserts host markup (bootstrap script, PWA links) at the beginning of the document head of an app's HTML.
 * Text based on purpose: the app's HTML is never re-serialized, so the app stays byte-identical otherwise.
 * WordPress-free, so it can be tested standalone.
 */
final class HtmlInjector {

  /**
   * Inserts the markup directly after the opening head tag, so host scripts run before every app script.
   * Without a head tag it is inserted after the opening html tag or, as last resort, at the very beginning
   * (after a doctype).
   */
  public static function injectIntoHead(string $html, string $markup): string {
    if ($markup === '') {
      return $html;
    }
    if (preg_match('/<head(\s[^>]*)?>/i', $html, $match, PREG_OFFSET_CAPTURE) === 1) {
      $position = $match[0][1] + strlen($match[0][0]);
      return substr($html, 0, $position) . "\n" . $markup . substr($html, $position);
    }
    if (preg_match('/<html(\s[^>]*)?>/i', $html, $match, PREG_OFFSET_CAPTURE) === 1) {
      $position = $match[0][1] + strlen($match[0][0]);
      return substr($html, 0, $position) . "\n<head>\n" . $markup . "</head>" . substr($html, $position);
    }
    if (preg_match('/^\s*<!doctype[^>]*>/i', $html, $match) === 1) {
      return $match[0] . "\n" . $markup . substr($html, strlen($match[0]));
    }
    return $markup . $html;
  }

  /**
   * True if the HTML already contains a link element with the given rel value (e.g. 'manifest', 'apple-touch-icon').
   */
  public static function hasLinkRel(string $html, string $rel): bool {
    $pattern = '/<link\b[^>]*\brel\s*=\s*["\']?[^"\'>]*\b' . preg_quote($rel, '/') . '\b/i';
    return preg_match($pattern, $html) === 1;
  }

  /**
   * True if the HTML already contains a meta element with the given name.
   */
  public static function hasMetaName(string $html, string $name): bool {
    $pattern = '/<meta\b[^>]*\bname\s*=\s*["\']?' . preg_quote($name, '/') . '["\'\s>]/i';
    return preg_match($pattern, $html) === 1;
  }

}

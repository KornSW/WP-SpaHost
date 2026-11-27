<?php

declare(strict_types=1);

namespace KornSW\SpaHost\HostContract;

/**
 * Static endpoint mappings configured by the administrator (host contract ALPHA 0.1.0, section 4).
 * One mapping: {"endpointType": "...", "infrastructureZone": "/" | "*", "apps": "*" | ["app-id", ...],
 * "address": "...", "transport": "ujmw-http" | "ujmw-queue" | "http" | ..., "metadataJson": null | "..."}.
 * The endpoint-type expression is compared unchanged (Endpoint Discovery owns its semantics).
 * WordPress-free, so it can be tested standalone.
 */
final class EndpointMappings {

  public const STATUS_RESOLVED = 'resolved';

  public const STATUS_NOT_FOUND = 'notFound';

  public const STATUS_DELEGATE = 'delegate';

  public const STATUS_DENIED = 'denied';

  public const TRANSPORTS = ['ujmw-http', 'ujmw-in-memory', 'ujmw-queue', 'http'];

  /**
   * Validates and normalizes the mappings JSON from the admin form.
   *
   * @param list<string> $errors Receives the validation errors.
   * @return list<array<string, mixed>>
   */
  public static function parse(string $json, array &$errors): array {
    $errors = [];
    $json = trim($json);
    if ($json === '') {
      return [];
    }
    $data = json_decode($json, true);
    if (!is_array($data) || !array_is_list($data)) {
      $errors[] = 'Endpoint mappings must be a JSON array of objects.';
      return [];
    }
    $mappings = [];
    foreach ($data as $index => $item) {
      $label = 'Mapping ' . ($index + 1) . ': ';
      if (!is_array($item)) {
        $errors[] = $label . 'must be an object.';
        continue;
      }
      $endpointType = $item['endpointType'] ?? null;
      $address = $item['address'] ?? null;
      if (!is_string($endpointType) || trim($endpointType) === '') {
        $errors[] = $label . '"endpointType" is required.';
        continue;
      }
      if (!is_string($address) || trim($address) === '') {
        $errors[] = $label . '"address" is required.';
        continue;
      }
      $transport = $item['transport'] ?? 'ujmw-http';
      if (!is_string($transport) || trim($transport) === '') {
        $errors[] = $label . '"transport" must be a string.';
        continue;
      }
      $zone = $item['infrastructureZone'] ?? '*';
      if (!is_string($zone) || $zone === '') {
        $errors[] = $label . '"infrastructureZone" must be a string ("*" matches every zone).';
        continue;
      }
      $apps = $item['apps'] ?? '*';
      if ($apps !== '*') {
        if (!is_array($apps) || !array_is_list($apps) || count(array_filter($apps, 'is_string')) !== count($apps)) {
          $errors[] = $label . '"apps" must be "*" or an array of app ids.';
          continue;
        }
      }
      $metadataJson = $item['metadataJson'] ?? null;
      if ($metadataJson !== null && (!is_string($metadataJson) || !json_validate($metadataJson))) {
        $errors[] = $label . '"metadataJson" must be null or a string containing JSON.';
        continue;
      }
      $mappings[] = [
        'endpointType' => trim($endpointType),
        'infrastructureZone' => $zone,
        'apps' => $apps,
        'address' => trim($address),
        'transport' => trim($transport),
        'metadataJson' => $metadataJson,
      ];
    }
    return $mappings;
  }

  /**
   * Resolves an endpoint type for an app: all matching mappings in configured order.
   *
   * @param list<array<string, mixed>> $mappings Normalized mappings (see 'parse').
   * @param string $unresolvedStatus Status when nothing matches: 'delegate' or 'notFound'.
   * @return array{status: string, endpoints: list<array<string, mixed>>}
   */
  public static function resolve(array $mappings, string $appId, string $endpointType, string $infrastructureZone, string $unresolvedStatus): array {
    $endpoints = [];
    foreach ($mappings as $mapping) {
      if ($mapping['endpointType'] !== $endpointType) {
        continue;
      }
      if ($mapping['infrastructureZone'] !== '*' && $mapping['infrastructureZone'] !== $infrastructureZone) {
        continue;
      }
      if ($mapping['apps'] !== '*' && !in_array($appId, $mapping['apps'], true)) {
        continue;
      }
      $endpoints[] = [
        'address' => $mapping['address'],
        'endpointType' => $endpointType,
        'transport' => $mapping['transport'],
        'metadataJson' => $mapping['metadataJson'],
      ];
    }
    if (count($endpoints) > 0) {
      return ['status' => self::STATUS_RESOLVED, 'endpoints' => $endpoints];
    }
    if ($unresolvedStatus === self::STATUS_NOT_FOUND) {
      return ['status' => self::STATUS_NOT_FOUND, 'endpoints' => []];
    }
    return ['status' => self::STATUS_DELEGATE, 'endpoints' => []];
  }

}

<?php
/**
 * COmanage Registry LDAP Matching Rules Trait
 *
 * Portions licensed to the University Corporation for Advanced Internet
 * Development, Inc. ("UCAID") under one or more contributor license agreements.
 * See the NOTICE file distributed with this work for additional information
 * regarding copyright ownership.
 *
 * UCAID licenses this file to you under the Apache License, Version 2.0
 * (the "License"); you may not use this file except in compliance with the
 * License. You may obtain a copy of the License at:
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry-plugins
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace LdapConnector\Lib\Traits;

use LdapConnector\Lib\Enum\LdapMatchingRuleEnum;

/**
 * Client-side approximation of LDAP equality matching rules (RFC 4517 / RFC 4518).
 *
 * An LDAP attribute must not hold two values that are equal under the attribute's
 * EQUALITY matching rule (RFC 4511). If an add or modify carries such values, the
 * server rejects the whole operation with attributeOrValueExists (code 20).
 * PHP's ldap extension does not implement matching rules on the client side, so
 * this trait turns each value into a comparison key according to the attribute's
 * rule. Two values are duplicates when their keys are identical.
 *
 * The keys are only used for comparison. The values sent to LDAP are never changed.
 */
trait LdapMatchingRulesTrait {
  /**
   * Obtain the attribute => matching rule map.
   *
   * Classes using this trait may override this method to add or replace entries
   * (keys must be lowercased base attribute names).
   *
   * @return array<string,string>
   * @since  COmanage Registry v5.4.0
   */
  protected function attributeMatchingRules(): array {
    return LdapMatchingRuleEnum::ATTRIBUTE_MATCHING_RULES;
  }

  /**
   * Determine the equality matching rule for an attribute.
   *
   * Attribute options (eg ";app-foo", ";lang-es") don't change the matching rule,
   * so they are removed before the lookup. Attribute names are case-insensitive.
   *
   * @param  string $attr Attribute name, possibly with options
   * @return string       Matching rule name (one of the LdapMatchingRuleEnum constants)
   * @since  COmanage Registry v5.4.0
   */
  protected function attributeMatchingRule(string $attr): string {
    $base = strtolower(trim(explode(';', $attr, 2)[0]));

    return $this->attributeMatchingRules()[$base] ?? LdapMatchingRuleEnum::CASE_IGNORE;
  }

  /**
   * Comparison key for caseIgnoreMatch.
   *
   * RFC 4517 section 4.2.11: two Directory Strings match if, after RFC 4518 string
   * preparation (transcode, map, Unicode NFKC normalization, prohibit, check bidi)
   * with case folding and insignificant space handling (leading and trailing spaces
   * removed, inner runs of spaces collapsed to one), they are the same.
   *
   * Approximation: NFKC (when intl is available), whitespace collapse, trim and
   * Unicode case folding. The RFC 4518 mapping and prohibited character tables are
   * not applied.
   *
   * @param  string $v Attribute value
   * @return string    Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function caseIgnoreMatchKey(string $v): string {
    if (!mb_check_encoding($v, 'UTF-8')) {
      // Not a valid Directory String, compare case-insensitively on ASCII only
      return strtolower(trim((string)preg_replace('/\s+/', ' ', $v)));
    }

    return mb_convert_case($this->prepareDirectoryString($v), MB_CASE_FOLD, 'UTF-8');
  }

  /**
   * Comparison key for caseIgnoreIA5Match.
   *
   * RFC 4517 section 4.2.13: like caseIgnoreMatch, but for IA5 (ASCII) strings.
   * Case is ignored and insignificant spaces are handled as for caseIgnoreMatch.
   *
   * Approximation: the caseIgnoreMatch key. For ASCII values this is the same as
   * lowercasing, and it stays safe for values that contain non-ASCII characters.
   *
   * @param  string $v Attribute value
   * @return string    Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function caseIgnoreIA5MatchKey(string $v): string {
    return $this->caseIgnoreMatchKey($v);
  }

  /**
   * Comparison key for caseExactMatch.
   *
   * RFC 4517 section 4.2.4: like caseIgnoreMatch, but without case folding. Two
   * Directory Strings match if they are the same after RFC 4518 string preparation
   * and insignificant space handling. Case is significant.
   *
   * Approximation: NFKC (when intl is available), whitespace collapse and trim.
   *
   * @param  string $v Attribute value
   * @return string    Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function caseExactMatchKey(string $v): string {
    if (!mb_check_encoding($v, 'UTF-8')) {
      return $this->octetStringMatchKey($v);
    }

    return $this->prepareDirectoryString($v);
  }

  /**
   * Comparison key for caseExactIA5Match.
   *
   * RFC 4517 section 4.2.3: like caseExactMatch, but for IA5 (ASCII) strings.
   * Case is significant; insignificant spaces are handled as for caseExactMatch.
   *
   * Approximation: the caseExactMatch key.
   *
   * @param  string $v Attribute value
   * @return string    Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function caseExactIA5MatchKey(string $v): string {
    return $this->caseExactMatchKey($v);
  }

  /**
   * Comparison key for octetStringMatch.
   *
   * RFC 4517 section 4.2.27: two values match only if they have the same length
   * and are identical octet by octet. No string preparation is applied.
   *
   * This method intentionally returns the value unchanged: octet strings are
   * compared exactly, so there is nothing to normalize (no case folding, no
   * space handling, no Unicode normalization). It exists so that attributes
   * mapped to octetStringMatch (e.g. userPassword, sshPublicKey) are compared
   * exactly instead of falling back to caseIgnoreMatch, which would merge
   * distinct values that differ only in case. It is also the safe fallback
   * key for values that are not valid UTF-8.
   *
   * @param  string $v Attribute value
   * @return string    Comparison key (the value itself)
   * @since  COmanage Registry v5.4.0
   */
  protected function octetStringMatchKey(string $v): string {
    return $v;
  }

  /**
   * Comparison key for distinguishedNameMatch.
   *
   * RFC 4517 section 4.2.15: two DNs match if they have the same number of RDNs
   * and each pair of RDNs in the same position matches. Two RDNs match if they
   * have the same set of attribute types (compared case-insensitively, with OIDs
   * and short names being equivalent) and each value is equal to the
   * corresponding value under that attribute type's own equality rule.
   *
   * Approximation: the DN is split with ldap_explode_dn(), escapes are decoded,
   * attribute types are lowercased, every value is compared with the
   * caseIgnoreMatch key, and the parts of a multi-valued RDN are sorted. OID and
   * short name equivalence and per-type rules are not handled. If the value can't
   * be parsed as a DN, the caseIgnoreMatch key of the whole value is used.
   *
   * @param  string $v Attribute value (a DN)
   * @return string    Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function distinguishedNameMatchKey(string $v): string {
    if (trim($v) === '') {
      return '';
    }

    $rdns = function_exists('ldap_explode_dn') ? @ldap_explode_dn($v, 0) : false;

    if (!is_array($rdns)) {
      return $this->caseIgnoreMatchKey($v);
    }

    unset($rdns['count']);

    $keys = [];

    foreach ($rdns as $rdn) {
      $parts = [];

      // Split a multi-valued RDN on unescaped "+"
      foreach (preg_split('/(?<!\\\\)\+/', (string)$rdn) as $ava) {
        $pos = strpos($ava, '=');

        if ($pos === false) {
          return $this->caseIgnoreMatchKey($v);
        }

        $type  = strtolower(trim(substr($ava, 0, $pos)));
        $value = $this->unescapeDnValue(trim(substr($ava, $pos + 1)));

        $parts[] = $type . '=' . rawurlencode($this->caseIgnoreMatchKey($value));
      }

      sort($parts, SORT_STRING);
      $keys[] = implode('+', $parts);
    }

    return implode(',', $keys);
  }

  /**
   * Comparison key for integerMatch.
   *
   * RFC 4517 section 4.2.19: two values match if they denote the same integer
   * (for example "007" and "7").
   *
   * Approximation: the sign and leading zeros are normalized as strings, so large
   * numbers work without bcmath. Values that aren't integers are compared as given
   * (after trimming).
   *
   * @param  string $v Attribute value
   * @return string    Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function integerMatchKey(string $v): string {
    $v = trim($v);

    if (!preg_match('/^([+-]?)0*(\d+)$/', $v, $m)) {
      return $v;
    }

    $digits = $m[2];

    return ($m[1] === '-' && $digits !== '0') ? '-' . $digits : $digits;
  }

  /**
   * Comparison key for numericStringMatch.
   *
   * RFC 4517 section 4.2.22: two Numeric Strings match if they are the same after
   * all space characters have been removed.
   *
   * @param  string $v Attribute value
   * @return string    Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function numericStringMatchKey(string $v): string {
    return str_replace(' ', '', $v);
  }

  /**
   * Comparison key for telephoneNumberMatch.
   *
   * RFC 4517 section 4.2.29: like caseIgnoreMatch, but all spaces and hyphen
   * characters (U+002D, U+2010-U+2015, U+2212, U+FE58, U+FE63, U+FF0D) are
   * removed before the values are compared (RFC 4518 section 2.6.3).
   *
   * @param  string $v Attribute value
   * @return string    Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function telephoneNumberMatchKey(string $v): string {
    if (mb_check_encoding($v, 'UTF-8')) {
      $stripped = preg_replace('/[\s\x{002D}\x{2010}-\x{2015}\x{2212}\x{FE58}\x{FE63}\x{FF0D}]+/u', '', $v);
    } else {
      $stripped = preg_replace('/[\s\-]+/', '', $v);
    }

    return $this->caseIgnoreMatchKey($stripped ?? $v);
  }

  /**
   * Comparison key for generalizedTimeMatch.
   *
   * RFC 4517 section 4.2.16: two values match if they denote the same point in
   * time. Values without a time zone are local times and only match other local
   * times. Missing minutes, seconds or fractions are treated as zero, and a
   * fraction applies to the last unit given (hour, minute or second).
   *
   * Approximation: the value (YYYYMMDDHH[MM[SS]][(.|,)fraction][Z|+-HH[MM]]) is
   * parsed, converted to UTC when it carries a time zone, and formatted as
   * "YmdHis.u" plus "Z" (UTC) or nothing (local time). Values that can't be parsed
   * are compared as given (after trimming).
   *
   * @param  string $v Attribute value
   * @return string    Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function generalizedTimeMatchKey(string $v): string {
    $v = trim($v);

    if (!preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})?(\d{2})?(?:[.,](\d+))?(Z|[+-]\d{2}(?:\d{2})?)?$/i', $v, $m)) {
      return $v;
    }

    $year   = (int)$m[1];
    $month  = (int)$m[2];
    $day    = (int)$m[3];
    $hour   = (int)$m[4];
    $minute = (int)($m[5] ?? '' ?: 0);
    $second = (int)($m[6] ?? '' ?: 0);
    $zone   = strtoupper($m[8] ?? '');

    if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 60) {
      return $v;
    }

    try {
      if ($zone === '' || $zone === 'Z') {
        $tz = new \DateTimeZone('UTC');
      } else {
        $tz = new \DateTimeZone(substr($zone, 0, 3) . ':' . (substr($zone, 3, 2) ?: '00'));
      }

      $dt = (new \DateTimeImmutable('@0'))
        ->setTimezone($tz)
        ->setDate($year, $month, $day)
        ->setTime($hour, $minute, $second);

      // The fraction applies to the last unit given (hour, minute or second)
      if (($m[7] ?? '') !== '') {
        $unitSeconds = ($m[6] ?? '') !== '' ? 1 : ((($m[5] ?? '') !== '') ? 60 : 3600);
        $micro = (int)round((float)('0.' . $m[7]) * $unitSeconds * 1000000);

        $dt = $dt->modify('+' . intdiv($micro, 1000000) . ' seconds');
        $dt = $dt->setTime(
          (int)$dt->format('H'),
          (int)$dt->format('i'),
          (int)$dt->format('s'),
          $micro % 1000000
        );
      }

      if ($zone === '') {
        return $dt->format('YmdHis.u');
      }

      return $dt->setTimezone(new \DateTimeZone('UTC'))->format('YmdHis.u') . 'Z';
    } catch (\Throwable $e) {
      return $v;
    }
  }

  /**
   * Comparison key of a value, according to the attribute's equality matching rule.
   *
   * @param  string $attr  Attribute name, possibly with options
   * @param  mixed  $value Attribute value
   * @return string        Comparison key
   * @since  COmanage Registry v5.4.0
   */
  protected function attributeValueKey(string $attr, mixed $value): string {
    $v = (string)$value;

    return match ($this->attributeMatchingRule($attr)) {
      LdapMatchingRuleEnum::CASE_EXACT       => $this->caseExactMatchKey($v),
      LdapMatchingRuleEnum::CASE_EXACT_IA5   => $this->caseExactIA5MatchKey($v),
      LdapMatchingRuleEnum::CASE_IGNORE_IA5  => $this->caseIgnoreIA5MatchKey($v),
      LdapMatchingRuleEnum::OCTET_STRING     => $this->octetStringMatchKey($v),
      LdapMatchingRuleEnum::DN               => $this->distinguishedNameMatchKey($v),
      LdapMatchingRuleEnum::INTEGER          => $this->integerMatchKey($v),
      LdapMatchingRuleEnum::NUMERIC_STRING   => $this->numericStringMatchKey($v),
      LdapMatchingRuleEnum::TELEPHONE_NUMBER => $this->telephoneNumberMatchKey($v),
      LdapMatchingRuleEnum::GENERALIZED_TIME => $this->generalizedTimeMatchKey($v),
      default                                => $this->caseIgnoreMatchKey($v),
    };
  }

  /**
   * Remove values of a single attribute that are equal under its matching rule.
   *
   * The first value seen for each comparison key is kept, unchanged and in its
   * original position. Scalars, null and empty arrays (modify "clear" semantics)
   * are returned unchanged.
   *
   * @param  string $attr   Attribute name, possibly with options
   * @param  mixed  $values Attribute value(s)
   * @return mixed          De-duplicated values (re-indexed list), or $values unchanged
   * @since  COmanage Registry v5.4.0
   */
  protected function uniqueAttributeValues(string $attr, mixed $values): mixed {
    if (!is_array($values) || empty($values)) {
      return $values;
    }

    $seen = [];
    $ret = [];

    foreach ($values as $value) {
      if (!is_scalar($value) && $value !== null && !($value instanceof \Stringable)) {
        // Not something we can compare, keep it as is
        $ret[] = $value;
        continue;
      }

      $key = $this->attributeValueKey($attr, $value);

      if (isset($seen[$key])) {
        continue;
      }

      $seen[$key] = true;
      $ret[] = $value;
    }

    return $ret;
  }

  /**
   * Remove duplicate values from every attribute of an LDAP attribute array.
   *
   * @param  array<string,mixed> $attributes LDAP attributes keyed by attribute name
   * @return array<string,mixed>             De-duplicated attributes
   * @since  COmanage Registry v5.4.0
   */
  protected function uniqueAllAttributeValues(array $attributes): array {
    foreach ($attributes as $attr => $values) {
      $attributes[$attr] = $this->uniqueAttributeValues((string)$attr, $values);
    }

    return $attributes;
  }

  /**
   * Apply the string preparation shared by the caseIgnore and caseExact rules:
   * Unicode NFKC normalization (RFC 4518 section 2.3, when intl is available) and
   * insignificant space handling (RFC 4518 section 2.6.1).
   *
   * @param  string $v Valid UTF-8 value
   * @return string    Prepared value
   * @since  COmanage Registry v5.4.0
   */
  protected function prepareDirectoryString(string $v): string {
    if (class_exists(\Normalizer::class)) {
      $normalized = \Normalizer::normalize($v, \Normalizer::FORM_KC);

      if (is_string($normalized)) {
        $v = $normalized;
      }
    }

    return trim((string)(preg_replace('/\s+/u', ' ', $v) ?? $v));
  }

  /**
   * Decode the escapes of an RDN value as returned by ldap_explode_dn()
   * ("\XX" hex pairs and "\c" escaped characters, RFC 4514 section 2.4).
   *
   * @param  string $v Escaped RDN value
   * @return string    Decoded value
   * @since  COmanage Registry v5.4.0
   */
  protected function unescapeDnValue(string $v): string {
    return (string)preg_replace_callback(
      '/\\\\([0-9A-Fa-f]{2}|.)/s',
      static fn(array $m): string => strlen($m[1]) === 2 ? chr(hexdec($m[1])) : $m[1],
      $v
    );
  }
}

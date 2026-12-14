<?php
/*
 * Copyright (C) 2025 SYSTOPIA GmbH
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Lesser General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option) any
 * later version.

 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types = 1);

namespace Civi\Civioffice\PhpWord\Util;

final class DocxUtil {

  /**
   * Combines runs (element r) that have no visible impact, i.e. have the same
   * properties as the previous run, but only differ in identifiers used to
   * track the editing session (attributes rsidDel, rsidRPr, and rsidR).
   *
   * Runs won't be combined if there are elements between the runs. Thus, you
   * might want to drop annotations before.
   *
   * Runs without content (i.e. no t element) are ignored.
   *
   * See:
   * 17.3.2 Run https://ooxml.info/docs/17/17.3/17.3.2/
   * 17.3.3 Run Content https://ooxml.info/docs/17/17.3/17.3.3/
   * 17.3.2.25 r Attributes https://ooxml.info/docs/17/17.3/17.3.2/17.3.2.25/#attributes
   *
   * @template T of string|array<string>
   *
   * @phpstan-param T $xml
   *
   * @phpstan-return T
   *
   * @see dropAnnotations()
   */
  public static function combineRuns(string|array $xml): string|array {
    if (is_array($xml)) {
      // @phpstan-ignore return.type
      return array_map(__METHOD__, $xml);
    }

    $rRegex = '<w:r(?: w:(rsidDel|rsidRPr|rsidR)="[^"]+")*>';
    $rPrRegex = '(<w:rPr>(?:(?!</w:rPr>).)*</w:rPr>|<w:rPr/>)';
    $tRegex = '<w:t(?: xml:space="[^"]*")?>';
    // Matches if two w:r with w:t have the same w:rPr (if any). The first w:r
    // may have content before w:t the second one, must not have content before w:t.
    // <whitespace>: Whitespace in first w:r before first element (used to preserve whitespace in the result).
    // <rPr>: The w:rPr element (if any).
    // <not_t>: Content in the first w:r before w:t (if any).
    // <t_tag>: The opening w:t tag.
    // <t_content>: Content of w:t.
    // <remaining>: Characters after second w:t. (Normally only white space and closing w:r tag.)
    $run1Regex =
      "#$rRegex(?<whitespace>\s*)(?<rPr>(?:$rPrRegex)?)(?<not_t>(?:(?!$tRegex).)*)"
      . "(?<t_tag>$tRegex)(?<t_content>(?:(?!</w:t>).)*)</w:t>\s*</w:r>#s";
    // The second run must not have content before w:t.
    $run2Regex =
      "#$rRegex\s*(?<rPr>(?:$rPrRegex)?)\s*"
      . "(?<t_tag>$tRegex)(?<t_content>(?:(?!</w:t>).)*)</w:t>(?<whitespace>\s*)</w:r>#s";

    // Find run that contains text.
    $run1 = XmlUtil::findContainingXmlBlock($xml, "/$tRegex/", 'w:r');
    while (FALSE !== $run1) {
      // Find second run that contains text.
      $run2 = XmlUtil::findContainingXmlBlock($xml, "/$tRegex/", 'w:r', $run1['end']);
      if (FALSE === $run2) {
        break;
      }

      $betweenRunsSlice = XmlUtil::getSlice($xml, $run1['end'], $run2['start']);
      if (preg_match('/^\s*$/', $betweenRunsSlice) !== 1) {
        // There's not only whitespace between the two runs.
        $run1 = $run2;
        continue;
      }

      $run1Slice = XmlUtil::getSlice($xml, $run1['start'], $run1['end']);
      $run2Slice = XmlUtil::getSlice($xml, $run2['start'], $run2['end']);

      $run1Match = preg_match($run1Regex, $run1Slice, $run1Matches);
      if (FALSE === $run1Match) {
        throw new \RuntimeException(preg_last_error_msg());
      }

      $run2Match = preg_match($run2Regex, $run2Slice, $run2Matches);
      if (FALSE === $run2Match) {
        throw new \RuntimeException(preg_last_error_msg());
      }

      if (!self::canCombineRuns($run1Matches, $run2Matches)) {
        $run1 = $run2;
        continue;
      }

      $t1Content = $run1Matches['t_content'];
      $t2Content = $run2Matches['t_content'];

      if ($run1Matches['t_tag'] === $run2Matches['t_tag']) {
        $tTag = $run1Matches['t_tag'];
      }
      else {
        $t1Content = self::toPreserveSpace($run1Matches['t_tag'], $t1Content);
        $t2Content = self::toPreserveSpace($run2Matches['t_tag'], $t2Content);
        $tTag = '<w:t xml:space="preserve">';
      }

      $runsCombined = "<w:r>{$run1Matches['whitespace']}{$run1Matches['rPr']}{$run1Matches['not_t']}"
        . "$tTag$t1Content$t2Content</w:t>{$run2Matches['whitespace']}</w:r>";

      $xml = XmlUtil::getSlice($xml, 0, $run1['start']) . $runsCombined . XmlUtil::getSlice($xml, $run2['end']);
      $run1['end'] = $run1['start'] + strlen($runsCombined);
    }

    // @phpstan-ignore return.type
    return $xml;
  }

  /**
   * Drops annotations. See https://ooxml.info/docs/17/17.13/.
   * This covers not all annotations, but at least those that affect text runs.
   *
   * @template T of string|array<string>
   *
   * @phpstan-param T $xml
   *
   * @phpstan-return T
   */
  public static function dropAnnotations(string|array $xml): string|array {
    // Remove bookmarks https://ooxml.info/docs/17/17.13/17.13.6/
    $xml = XmlUtil::dropEmptyElement($xml, 'w:bookmarkStart');
    $xml = XmlUtil::dropEmptyElement($xml, 'w:bookmarkEnd');

    // Remove comment anchor https://ooxml.info/docs/17/17.13/17.13.4/
    $xml = XmlUtil::dropEmptyElement($xml, 'w:commentRangeStart');
    $xml = XmlUtil::dropEmptyElement($xml, 'w:commentRangeEnd');
    $xml = XmlUtil::dropEmptyElement($xml, 'w:commentReference');

    // Remove deleted content https://ooxml.info/docs/17/17.13/17.13.5/17.13.5.14/
    $xml = XmlUtil::dropElement($xml, 'w:del');

    // Drop ins elements, but keep inserted content https://ooxml.info/docs/17/17.13/17.13.5/17.13.5.18/
    $xml = XmlUtil::blockElement($xml, 'w:ins');

    // Drop move annotation https://ooxml.info/docs/17/17.13/17.13.5/17.13.5.21/
    $xml = XmlUtil::dropEmptyElement($xml, 'w:moveFromRangeStart');
    $xml = XmlUtil::dropEmptyElement($xml, 'w:moveFromRangeEnd');
    $xml = XmlUtil::dropEmptyElement($xml, 'w:moveFrom');

    // https://ooxml.info/docs/17/17.13/17.13.5/17.13.5.22/
    $xml = XmlUtil::dropEmptyElement($xml, 'w:moveToRangeStart');
    $xml = XmlUtil::dropEmptyElement($xml, 'w:moveToRangeEnd');
    $xml = XmlUtil::blockElement($xml, 'w:moveTo');
    $xml = XmlUtil::dropElement($xml, 'w:moveFrom');

    // Remove pPrChange https://ooxml.info/docs/17/17.13/17.13.5/17.13.5.29/
    $xml = XmlUtil::dropElement($xml, 'w:pPrChange');

    // Remove rPrChange https://ooxml.info/docs/17/17.13/17.13.5/17.13.5.30/
    $xml = XmlUtil::dropElement($xml, 'w:rPrChange');

    // There are more revision annotations, but they don't affect run elements.
    // https://ooxml.info/docs/17/17.13/17.13.5/

    // Remove range permissions https://ooxml.info/docs/17/17.13/17.13.7/
    $xml = XmlUtil::dropEmptyElement($xml, 'w:permStart');
    $xml = XmlUtil::dropEmptyElement($xml, 'w:permEnd');

    // Remove spelling annotations https://ooxml.info/docs/17/17.13/17.13.8/
    return XmlUtil::dropEmptyElement($xml, 'w:proofErr');
  }

  /**
   * Splits a w:p into a list of w:p where each macro is in a separate w:p.
   *
   * @param string $extractedParagraphStyle
   *   Is set to the extracted paragraph style (w:pPr).
   * @param string $extractedTextRunStyle
   *   Is set to the extracted text run style (w:rPr).
   */
  public static function splitParagraphIntoParagraphs(
    string $paragraph,
    string $macroOpeningChars,
    string $macroClosingChars,
    string &$extractedParagraphStyle = '',
    string &$extractedTextRunStyle = ''
  ): string {
    $paragraph = XmlUtil::flattenXml($paragraph);

    $matches = [];
    preg_match('#<w:pPr(?:(?!<w:pPr).)*</w:pPr>#', $paragraph, $matches);
    $extractedParagraphStyle = $matches[0] ?? '';

    // Get the formatting (w:rPr) of the macro, i.e. the placeholder "${token}". In
    // a paragraph, each piece of text with its own formatting is a separate w:r
    // element ("text run"), e.g. a bold label and the text after it. So we need the
    // w:r that contains the macro. It might have attributes: <w:r w:rsidR="...">.
    $macroRegex = preg_quote($macroOpeningChars, '#');
    preg_match("#<w:r[ >](?:(?!<w:r[ >]).)*?$macroRegex#", $paragraph, $matches);
    preg_match('#<w:rPr(?:(?!<w:rPr).)*</w:rPr>#', $matches[0] ?? '', $matches);
    $extractedTextRunStyle = $matches[0] ?? '';

    $result = str_replace(
      [
        '<w:t>',
        $macroOpeningChars,
        $macroClosingChars,
      ],
      [
        '<w:t xml:space="preserve">',
        sprintf(
          '</w:t></w:r></w:p><w:p>%s<w:r><w:t xml:space="preserve">%s' . $macroOpeningChars,
          $extractedParagraphStyle,
          $extractedTextRunStyle
        ),
        sprintf(
          $macroClosingChars . '</w:t></w:r></w:p><w:p>%s<w:r>%s<w:t xml:space="preserve">',
          $extractedParagraphStyle,
          $extractedTextRunStyle
        ),
      ],
      $paragraph
    );

    // Remove empty paragraphs that might have been created before/after the
    // macro. Word and Google Docs add attributes to the elements, and there might
    // be additional w:r elements without text.
    $attributes = '(?: [^>]*)?';
    $runWithoutText = "<w:r$attributes>(?:<w:rPr(?:(?!<w:rPr).)*</w:rPr>)?</w:r>";
    $emptyParagraphRegex = "#<w:p$attributes>" . preg_quote($extractedParagraphStyle, '#')
      . "<w:r$attributes>" . preg_quote($extractedTextRunStyle, '#') . '<w:t xml:space="preserve"></w:t></w:r>'
      . "(?:$runWithoutText)*</w:p>#";

    // @phpstan-ignore return.type
    return preg_replace($emptyParagraphRegex, '', $result);
  }

  /**
   * @template T1 of array{rPr: string, ...}
   * @template T2 of array{rPr: string, ...}
   * @param array{}|T1 $run1Matches
   * @param array{}|T2 $run2Matches
   *
   * @phpstan-assert-if-true T1 $run1Matches
   * @phpstan-assert-if-true T2 $run2Matches
   */
  private static function canCombineRuns(array $run1Matches, array $run2Matches): bool {
    if ([] === $run1Matches || [] === $run2Matches) {
      return FALSE;
    }

    // If there's no rPr element we use <w:rPr/> so one run might have no rPr
    // element and the other one an empty rPr element, but they'll still be
    // combined.
    $rPr1 = '' === $run1Matches['rPr'] ? '<w:rPr/>' : $run1Matches['rPr'];
    $rPr2 = '' === $run2Matches['rPr'] ? '<w:rPr/>' : $run2Matches['rPr'];

    return $rPr1 === $rPr2;
  }

  private static function toPreserveSpace(string $tTag, string $tContent): string {
    if ('<w:t xml:space="replace">' === $tTag) {
      // Replace all white space characters with spaces.
      // @phpstan-ignore return.type
      return preg_replace('/\s/', ' ', $tContent);
    }

    if ('<w:t xml:space="preserve">' !== $tTag) {
      // Collapse white space.
      // @phpstan-ignore return.type
      return preg_replace('/\s+/', ' ', $tContent);
    }

    return $tContent;
  }

}

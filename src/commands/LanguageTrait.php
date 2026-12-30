<?php

namespace potrans\commands;

use Gettext\Translations;
use Symfony\Component\Console\Exception\InvalidOptionException;

/**
 * Target language detection shared by all commands
 */
trait LanguageTrait {

	/**
	 * Detect target language from the Language header or from the file name (cs.po, cs_CZ.po, example-cs_CZ.po)
	 *
	 * @param array<string, string> $variants regional locales with their language codes, region is removed from others
	 */
	private function detectLanguage(Translations $translations, string $filename, array $variants): string {
		$header = $this->parseLocale((string) $translations->getLanguage());

		$name = pathinfo($filename, PATHINFO_FILENAME);
		$file = $this->parseLocale($name);
		if ($file === null && preg_match('/[-_.]([a-z]{2}(?:[_-](?:[A-Z]{2}|[A-Z][a-z]{3}|\d{3}))?)$/', $name, $match)) {
			$file = $this->parseLocale($match[1]);
		}

		// File name can only add a region to the header, e.g. "pt" in pt_BR.po
		$locale = $header ?? $file;
		if ($header !== null && $file !== null && str_starts_with($file, $header . '-')) {
			$locale = $file;
		}

		if ($locale === null) {
			throw new InvalidOptionException('Unable to detect target language, use --to option');
		}

		return $variants[$locale] ?? explode('-', $locale)[0];
	}

	/**
	 * Convert locale to lowercase language with optional region or script, e.g. cs_CZ.UTF-8 to cs-cz
	 */
	private function parseLocale(string $locale): ?string {
		if (!preg_match('/^([a-z]{2,3})(?:[_-]([a-z]{4}|[a-z]{2}|\d{3}))?(?:[_-][a-z]{2})?(?:[.@].*)?$/i', trim($locale), $match)) {
			return null;
		}

		return strtolower($match[1] . (empty($match[2]) ? '' : '-' . $match[2]));
	}
}

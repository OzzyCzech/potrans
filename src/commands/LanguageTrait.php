<?php

namespace potrans\commands;

use Gettext\Headers;
use Gettext\Languages\Language;
use Gettext\Translations;
use potrans\PluralForms;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Detection of the target language, regional languages are defined in LANGUAGE_VARIANTS
 */
trait LanguageTrait {

	/**
	 * Detect target language from the Language header or from the file name (cs.po, cs_CZ.po, example-cs_CZ.po)
	 */
	private function detectLanguage(Translations $translations, string $filename, string $from, OutputInterface $output): string {
		$header = $this->parseLocale((string) $translations->getLanguage());
		$file = $this->parseFilename(pathinfo($filename, PATHINFO_FILENAME));

		if ($header === null && $file === null) {
			throw new InvalidOptionException('Unable to detect target language, use --to option');
		}

		if ($header === null || $file === null) {
			return $this->resolveLanguage($header ?? $file);
		}

		if ($this->getBaseLanguage($header) === $this->getBaseLanguage($file)) {
			// File name can only add a region to the header, e.g. "pt" in pt_BR.po
			return $this->resolveLanguage(str_contains($header, '-') ? $header : $file);
		}

		// Header copied from the source language template
		if ($this->getBaseLanguage($header) === $this->getBaseLanguage($from)) {
			return $this->resolveLanguage($file);
		}

		$output->writeln(sprintf(
			'<comment>Language header "%s" does not match the file name "%s", using the header. Use --to option to change it.</comment>',
			$translations->getLanguage(),
			basename($filename)
		));

		return $this->resolveLanguage($header);
	}

	/**
	 * Set Language header to the target language, equivalent header (e.g. cs_CZ for cs) is kept
	 */
	private function updateLanguageHeader(Translations $translations, string $to): void {
		$target = $this->parseLocale($to);
		if ($target === null) {
			return;
		}

		$language = $this->resolveLanguage($target);
		$header = $this->parseLocale((string) $translations->getLanguage());
		if ($header === null || $this->resolveLanguage($header) !== $language) {
			$translations->getHeaders()->setLanguage(str_replace('-', '_', $language));

			// Plural forms belong to the previous language
			if ($header !== null && $this->getBaseLanguage($header) !== $this->getBaseLanguage($language)) {
				$forms = PluralForms::fromLanguage($language);
				$forms
					? $translations->getHeaders()->set(Headers::HEADER_PLURAL, $forms->getHeader())
					: $translations->getHeaders()->delete(Headers::HEADER_PLURAL);
			}
		}
	}

	/**
	 * Return language code for the API, region is removed when it is not supported
	 */
	private function resolveLanguage(string $locale): string {
		return static::LANGUAGE_VARIANTS[$locale] ?? $this->getBaseLanguage($locale);
	}

	private function getBaseLanguage(string $locale): string {
		return strtolower(substr($locale, 0, strcspn($locale, '_-')));
	}

	/**
	 * Find locale of a known language in the file name without extension
	 */
	private function parseFilename(string $name): ?string {
		$patterns = [
			// whole name in any case: cs, pt-br, zh_Hant_TW
			'/^([a-z]{2}(?:[_-](?:hans|hant|latn|cyrl|arab))?(?:[_-](?:[a-z]{2}|\d{3}))?)$/i',
			// end of the name: fil, example-cs, example-cs_CZ
			'/(?:^|[-_.])([a-z]{2,3}(?:[_-][A-Z][a-z]{3})?(?:[_-](?:[A-Z]{2}|\d{3}))?)$/',
		];

		foreach ($patterns as $pattern) {
			if (preg_match($pattern, $name, $match) && Language::getById($this->getBaseLanguage($match[1])) !== null) {
				return $this->parseLocale($match[1]);
			}
		}

		return null;
	}

	/**
	 * Convert locale to lowercase language with optional script or region, e.g. cs_CZ.UTF-8 to cs-cz
	 */
	private function parseLocale(string $locale): ?string {
		if (!preg_match('/^([a-z]{2,3})(?:[_-]([a-z]{4}|[a-z]{2}|\d{3}))?(?:[_-][a-z]{2})?(?:[.@].*)?$/i', trim($locale), $match)) {
			return null;
		}

		return strtolower($match[1] . (empty($match[2]) ? '' : '-' . $match[2]));
	}
}

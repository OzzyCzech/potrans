<?php

namespace potrans\translator;

use Gettext\Translation;
use potrans\PluralForms;

abstract class TranslatorAbstract implements Translator, PluralTranslator {

	/** Placeholders such as {name}, {{ name }}, %count%, %(name)s, %s and %1$s */
	protected const PLACEHOLDERS = '%%|%[a-z_][\w.-]*%|%\(\w+\)[a-z]|%(?:\d+\$)?[-+0#]*\d*(?:\.\d+)?(?:hh?|ll?|[zjtL])?[bcdeEfFgGosuxXi@]|\{\{?\s*[\w.$-]+\s*\}?\}';

	/** Placeholders of the number, the first pattern with exactly one match is used */
	private const NUMBERS = [
		'~%(?:\d+\$)?[diu]|%\(\w+\)[diu]~',
		'~\{\{?\s*(?:count|n|num|number|total)\s*\}?\}|%(?:count|n|num|number|total)%~i',
		'~%(?:\d+\$)?s~',
	];

	protected string $to;
	protected string $from;

	/**
	 * @param string $from
	 * @return Translator
	 */
	public function from(string $from): Translator {
		$this->from = $from;
		return $this;
	}

	/**
	 * @param string $to
	 * @return Translator
	 */
	public function to(string $to): Translator {
		$this->to = $to;
		return $this;
	}

	public function getPluralTranslations(Translation $sentence, PluralForms $forms): array {
		[$singular, $plural] = $this->getSourceTexts($sentence);
		$hasNumber = $this->findNumber($plural) !== null;

		$translations = [];
		foreach ($forms->getExamples() as $form => $numbers) {
			// The same form can be used for 1 and 21, the singular text ("One file") is wrong there
			$others = array_values(array_filter($numbers, fn(int $number) => $number > 1));
			$isSingular = in_array(1, $numbers, true) && (!$others || !$hasNumber);

			$translations[$form] = $this->translatePluralForm(
				$sentence->withOriginal($isSingular ? $singular : $plural),
				$isSingular ? [1] : ($others ?: $numbers)
			);
		}

		return $translations;
	}

	/**
	 * Translate the text with a real number, so the service chooses the right form, and put the placeholder back
	 *
	 * @param Translation $sentence sentence with the singular or plural text as the original
	 * @param int[] $numbers examples of numbers for the form
	 */
	protected function translatePluralForm(Translation $sentence, array $numbers): string {
		$text = $sentence->getOriginal();
		$placeholder = $this->findNumber($text);

		if ($placeholder !== null) {
			foreach (array_slice($numbers, 0, 2) as $number) {
				$pattern = '~(?<![\d%])(?<!\d[.,])' . $number . '(?![\d$]|[.,]\d)~';
				$example = str_replace($placeholder, (string) $number, $text);
				if (preg_match_all($pattern, $example) !== 1) {
					continue; // the same number is also in the text
				}

				$translation = $this->getTranslation($sentence->withOriginal($example));
				if (preg_match_all($pattern, $translation, $matches, PREG_OFFSET_CAPTURE) === 1) {
					return substr_replace($translation, $placeholder, $matches[0][0][1], strlen((string) $number));
				}
			}
		}

		return $this->getTranslation($sentence);
	}

	/**
	 * @return array{string, string} singular and plural text to translate
	 */
	protected function getSourceTexts(Translation $sentence): array {
		return [$sentence->getOriginal(), (string) $sentence->getPlural()];
	}

	private function findNumber(string $text): ?string {
		foreach (self::NUMBERS as $pattern) {
			$count = preg_match_all($pattern, $text, $matches);
			if ($count > 0) {
				return $count === 1 ? $matches[0][0] : null;
			}
		}

		return null;
	}

	/**
	 * Use whitespace around the original, services often trim it
	 */
	protected function keepOuterWhitespace(string $translation, string $original): string {
		if (trim($original, " \t\r\n") === '') {
			return $original;
		}

		$start = substr($original, 0, strspn($original, " \t\r\n"));
		$end = substr($original, strlen(rtrim($original, " \t\r\n")));

		return $start . trim($translation, " \t\r\n") . $end;
	}
}

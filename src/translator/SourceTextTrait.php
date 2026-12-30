<?php

namespace potrans\translator;

use Gettext\Translation;
use Gettext\Translations;

/**
 * Source text from the POT file (--pot) and its parts which are not translated (--ignore)
 */
trait SourceTextTrait {

	private ?Translations $pot = null;
	private ?string $regex = null;

	/**
	 * @throws \InvalidArgumentException when the regular expression is not valid
	 */
	private function setSource(?Translations $pot, ?string $regex): void {
		// Delimiter is a control character, so patterns can contain any printable character including slash
		$this->regex = $regex === null || $regex === '' ? null : "\x01" . $regex . "\x01u";
		$this->pot = $pot;

		if ($this->regex !== null && @preg_match($this->regex, '') === false) {
			throw new \InvalidArgumentException(sprintf('Invalid regular expression "%s": %s', $regex, preg_last_error_msg()));
		}
	}

	public function getCacheKey(Translation $sentence): string {
		$texts = $sentence->getPlural() ? $this->getSourceTexts($sentence) : [$this->getSourceText($sentence)];
		return serialize([...$texts, $this->regex]);
	}

	/**
	 * Return text from the POT file or the original
	 */
	private function getSourceText(Translation $sentence): string {
		return $this->pot?->find($sentence->getContext(), $sentence->getOriginal())?->getTranslation() ?: $sentence->getOriginal();
	}

	/**
	 * Return singular and plural text from the POT file or the original
	 *
	 * @return array{string, string}
	 */
	protected function getSourceTexts(Translation $sentence): array {
		$source = $this->pot?->find($sentence->getContext(), $sentence->getOriginal());

		return [
			$this->getSourceText($sentence),
			($source?->getPluralTranslations()[0] ?? '') ?: (string) $sentence->getPlural(),
		];
	}

	/**
	 * Use whitespace around the original, services often trim it
	 */
	private function keepOuterWhitespace(string $translation, string $original): string {
		$start = substr($original, 0, strspn($original, " \t\r\n"));
		$end = substr($original, strlen(rtrim($original, " \t\r\n")));

		return $start . trim($translation, " \t\r\n") . $end;
	}

	/**
	 * Find parts of the text which match the regular expression
	 *
	 * @return array<int, array{string, int}> non-empty matches with their offsets in bytes
	 */
	private function findIgnored(string $text): array {
		if ($this->regex === null) {
			return [];
		}

		if (preg_match_all($this->regex, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
			throw new \RuntimeException('Unable to apply regular expression: ' . preg_last_error_msg());
		}

		return array_values(array_filter($matches[0], fn(array $match) => $match[0] !== ''));
	}
}

<?php

namespace potrans\translator;

use DeepL\DeepLException;
use DeepL\TooManyRequestsException;
use Gettext\Translation;
use Gettext\Translations;

class DeepLTranslator extends TranslatorAbstract implements CacheKeyProvider {

	/** Control character, so patterns can contain any printable character including slash */
	private const DELIMITER = "\x01";

	private \DeepL\DeepLClient $translator;
	private ?Translations $pot;
	private ?string $regex;

	public function __construct(\DeepL\DeepLClient $translator, ?Translations $pot = null, ?string $regex = null) {
		$this->translator = $translator;
		$this->regex = $regex === null || $regex === '' ? null : self::DELIMITER . $regex . self::DELIMITER . 'u';
		$this->pot = $pot;

		if ($this->regex !== null && @preg_match($this->regex, '') === false) {
			throw new \InvalidArgumentException(sprintf('Invalid regular expression "%s": %s', $regex, preg_last_error_msg()));
		}
	}

	/**
	 * @param Translation $sentence
	 * @throws DeepLException
	 * @throws RateLimitException
	 * @return string
	 */
	public function getTranslation(Translation $sentence): string {
		$text = $this->getSourceText($sentence);
		if ($text === '') {
			return ''; // DeepL client rejects empty text
		}

		try {
			$response = $this->translator->translateText(
				$this->toXml($text),
				$this->from,
				$this->to,
				[
					'tag_handling' => 'xml',
					'ignore_tags' => 'keep',
				]
			);
		} catch (TooManyRequestsException $e) {
			throw RateLimitException::from($e);
		}

		return html_entity_decode(preg_replace('/<\/?keep>/i', '', $response->text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	public function getCacheKey(Translation $sentence): string {
		return serialize([$this->getSourceText($sentence), $this->regex]);
	}

	/**
	 * Escape text for XML and wrap ignored parts in <keep> tags
	 */
	private function toXml(string $text): string {
		if ($this->regex === null) {
			return $this->escape($text);
		}

		if (preg_match_all($this->regex, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
			throw new \RuntimeException('Unable to apply regular expression: ' . preg_last_error_msg());
		}

		$xml = '';
		$position = 0;
		foreach ($matches[0] as [$match, $offset]) {
			if ($match === '') {
				continue;
			}
			$xml .= $this->escape(substr($text, $position, $offset - $position));
			$xml .= '<keep>' . $this->escape($match) . '</keep>';
			$position = $offset + strlen($match);
		}

		return $xml . $this->escape(substr($text, $position));
	}

	private function escape(string $text): string {
		return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_XML1, 'UTF-8');
	}

	/**
	 * Return text from the POT file or the original
	 */
	private function getSourceText(Translation $sentence): string {
		return $this->pot?->find($sentence->getContext(), $sentence->getOriginal())?->getTranslation() ?: $sentence->getOriginal();
	}
}

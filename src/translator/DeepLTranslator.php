<?php

namespace potrans\translator;

use DeepL\DeepLException;
use DeepL\TooManyRequestsException;
use Gettext\Translation;
use Gettext\Translations;

class DeepLTranslator extends TranslatorAbstract implements CacheKeyProvider {

	use SourceTextTrait;

	private \DeepL\DeepLClient $translator;

	public function __construct(\DeepL\DeepLClient $translator, ?Translations $pot = null, ?string $regex = null) {
		$this->translator = $translator;
		$this->setSource($pot, $regex);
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

		return html_entity_decode(str_ireplace(['<keep>', '</keep>'], '', $response->text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	/**
	 * Escape text for XML and wrap ignored parts in <keep> tags
	 */
	private function toXml(string $text): string {
		$xml = '';
		$position = 0;
		foreach ($this->findIgnored($text) as [$match, $offset]) {
			$xml .= $this->escape(substr($text, $position, $offset - $position));
			$xml .= '<keep>' . $this->escape($match) . '</keep>';
			$position = $offset + strlen($match);
		}

		return $xml . $this->escape(substr($text, $position));
	}

	private function escape(string $text): string {
		return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_XML1, 'UTF-8');
	}
}

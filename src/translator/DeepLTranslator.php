<?php

namespace potrans\translator;

 use DeepL\DeepLException;
use Gettext\Translation;
use Gettext\Translations;

class DeepLTranslator extends TranslatorAbstract {

	private \DeepL\DeepLClient $translator;
	private ?Translations $pot;
	private ?string $regex;

	public function __construct(\DeepL\DeepLClient $translator, ?Translations $pot = null, ?string $regex = null) {
		$this->translator = $translator;
		$this->regex = $regex;
		$this->pot = $pot;
	}

	/**
	 * @param Translation $sentence
	 * @throws DeepLException
	 * @return string
	 */
	public function getTranslation(Translation $sentence): string {
		$text = $this->pot?->find($sentence->getContext(), $sentence->getOriginal())?->getTranslation() ?: $sentence->getOriginal();
		$text = htmlentities($text, ENT_SUBSTITUTE, 'UTF-8');
		if ($text === '') {
			return ''; // DeepL client rejects empty text
		}

		$response = $this->translator->translateText(
			$this->regex ? preg_replace('/(' . $this->regex . ')/', '<keep>$1</keep>', $text) : $text,
			$this->from,
			$this->to,
			[
				'tag_handling' => 'xml',
				'ignore_tags' => 'keep',
			]
		);

		return html_entity_decode(preg_replace('/<\/?keep>/i', '', $response->text), ENT_SUBSTITUTE, 'UTF-8');
	}
}

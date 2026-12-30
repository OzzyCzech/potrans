<?php

namespace potrans\translator;

use Gettext\Translation;
use potrans\PluralForms;

/**
 * Translator which supports sentences with plural forms (msgid_plural)
 */
interface PluralTranslator {

	/**
	 * @param Translation $sentence
	 * @param PluralForms $forms forms of the target language
	 * @return string[] translations of all forms in their order
	 */
	public function getPluralTranslations(Translation $sentence, PluralForms $forms): array;
}

<?php

namespace potrans\translator;

use Gettext\Translation;

/**
 * Translator with settings that change the translation of the same sentence
 */
interface CacheKeyProvider {

	/**
	 * @param Translation $sentence
	 * @return string everything besides the sentence and languages the translation depends on
	 */
	public function getCacheKey(Translation $sentence): string;
}

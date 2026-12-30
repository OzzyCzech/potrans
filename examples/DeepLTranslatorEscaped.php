<?php

namespace potrans\examples;

use DeepL\DeepLException;
use DeepL\TooManyRequestsException;
use Gettext\Translation;
use potrans\translator\RateLimitException;
use potrans\translator\TranslatorAbstract;
use Symfony\Component\Console\Input\InputInterface;

/**
 * There are two global variable $input and $output
 *
 * Usage:
 *
 * ./bin/potrans deepl ./tests/example-cs_CZ.po ~/Downloads --apikey=123456 --translator=examples/DeepLTranslatorEscaped.php --no-cache -vvv
 *
 * @see \potrans\commands\DeepLTranslatorCommand for more information
 */
class DeepLTranslatorEscaped extends TranslatorAbstract {

	private \DeepL\DeepLClient $translator;

	public function __construct(\DeepL\DeepLClient $translator) {
		$this->translator = $translator;
	}

	/**
	 * @throws DeepLException
	 * @throws RateLimitException
	 */
	public function getTranslation(Translation $sentence): string {
		if ($sentence->getOriginal() === '') {
			return ''; // DeepL client rejects empty text
		}

		try {
			$response = $this->translator->translateText(
				preg_replace('/\$([^$]+)\$/i', '<keep>$1</keep>', $sentence->getOriginal()) ?? $sentence->getOriginal(),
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

		return str_ireplace(['<keep>', '</keep>'], '$', $response->text);
	}
}

/** @var InputInterface $input */
$apikey = (string) $input->getOption('apikey');

/**
 * Return custom translator instance
 */
return new DeepLTranslatorEscaped(
	new \DeepL\DeepLClient($apikey),
);
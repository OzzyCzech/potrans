<?php

namespace potrans\examples;

use DeepL\DeepLException;
use DeepL\TooManyRequestsException;
use Gettext\Translation;
use potrans\translator\RateLimitException;
use potrans\translator\TranslatorAbstract;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * There are two global variable $input and $output
 *
 * Usage:
 *
 * ./bin/potrans deepl ./tests/example-cs_CZ.po ~/Downloads --apikey=123456 --translator=examples/DeepLTranslatorEscaped.php --no-cache -vvv
 *
 * @var InputInterface $input
 * @var OutputInterface $output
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
				preg_replace('/\$([^$]+)\$/i', '<keep>$1</keep>', $sentence->getOriginal()),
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

		return preg_replace('/<\/?keep>/i', '$', $response->text);
	}
}

$apikey = (string) $input->getOption('apikey');

/**
 * Return custom translator instance
 */
return new DeepLTranslatorEscaped(
	new \DeepL\DeepLClient($apikey),
);
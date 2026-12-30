<?php

namespace potrans\commands;

use DeepL\DeepLClient;
use potrans\translator\DeepLTranslator;
use potrans\translator\Translator;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

class DeepLTranslatorCommand extends TranslatorCommand {

	protected const CACHE_NAMESPACE = 'deepl';
	protected const SKIP_SAME_LANGUAGE = true;

	/** Regional target languages supported by DeepL */
	protected const LANGUAGE_VARIANTS = [
		'de-ch' => 'de-CH',
		'en-gb' => 'en-GB',
		'en-us' => 'en-US',
		'es-419' => 'es-419',
		'fr-ca' => 'fr-CA',
		'pt-br' => 'pt-BR',
		'pt-pt' => 'pt-PT',
		'zh-cn' => 'zh-Hans',
		'zh-hans' => 'zh-Hans',
		'zh-hant' => 'zh-Hant',
		'zh-hk' => 'zh-Hant',
		'zh-mo' => 'zh-Hant',
		'zh-tw' => 'zh-Hant',
	];

	protected function configure(): void {
		parent::configure();
		$this->addSourceTextOptions();
		$this->addOption('apikey', null, InputOption::VALUE_REQUIRED, 'Deepl API Key');
	}

	protected function checkCredentials(InputInterface $input, string $dir): void {
		$this->loadEnv($dir);

		if (!$this->getOptionOrEnv($input, 'apikey', 'DEEPL_API_KEY')) {
			throw new InvalidOptionException('DeepL API Key is required. Use --apikey option or set DEEPL_API_KEY in the environment or .env file.');
		}
	}

	protected function createTranslator(InputInterface $input, string $dir): Translator {
		return new DeepLTranslator(
			new DeepLClient($this->getOptionOrEnv($input, 'apikey', 'DEEPL_API_KEY')),
			$this->loadPot($input, $dir),
			$input->getOption('ignore')
		);
	}

	protected function formatLanguage(string $language): string {
		return strtoupper(str_replace('_', '-', $language));
	}

	protected function mapTargetLanguage(string $language): string {
		return match ($language) {
			'EN' => 'EN-GB',
			'PT' => 'PT-PT',
			'NO' => 'NB',
			default => $language,
		};
	}

	public function getDescription(): string {
		return 'Translate PO file with DeepL Translator API';
	}
}

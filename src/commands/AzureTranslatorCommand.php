<?php

namespace potrans\commands;

use GuzzleHttp\Client;
use potrans\translator\AzureTranslator;
use potrans\translator\Translator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

class AzureTranslatorCommand extends TranslatorCommand {

	protected const CACHE_NAMESPACE = 'azure';
	protected const SKIP_SAME_LANGUAGE = true;

	/** Regional target languages supported by Azure */
	protected const LANGUAGE_VARIANTS = [
		'es-mx' => 'es-MX',
		'fr-ca' => 'fr-CA',
		'iu-latn' => 'iu-Latn',
		'mn-cyrl' => 'mn-Cyrl',
		'mn-mong' => 'mn-Mong',
		'pt-br' => 'pt-BR',
		'pt-pt' => 'pt-PT',
		'sr-cyrl' => 'sr-Cyrl',
		'sr-latn' => 'sr-Latn',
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
		$this->addOption('apikey', null, InputOption::VALUE_REQUIRED, 'Azure Translator key')
			->addOption('region', null, InputOption::VALUE_REQUIRED, 'Azure resource region, e.g. westeurope (not needed for global resources)');
	}

	protected function checkCredentials(InputInterface $input, string $dir): void {
		$this->loadEnv($dir);

		$this->getApiKey($input);
	}

	protected function createTranslator(InputInterface $input, string $dir): Translator {
		return new AzureTranslator(
			new Client(['timeout' => 60]),
			$this->getApiKey($input),
			$this->getOptionOrEnv($input, 'region', 'AZURE_TRANSLATOR_REGION'),
			$this->loadPot($input, $dir),
			$input->getOption('ignore')
		);
	}

	private function getApiKey(InputInterface $input): string {
		return $this->getRequiredOptionOrEnv($input, 'apikey', 'AZURE_TRANSLATOR_KEY', 'Azure Translator key');
	}

	protected function formatLanguage(string $language): string {
		$language = str_replace('_', '-', $language);
		return self::LANGUAGE_VARIANTS[strtolower($language)] ?? $language;
	}

	public function getDescription(): string {
		return 'Translate PO file with Azure Translator API';
	}
}

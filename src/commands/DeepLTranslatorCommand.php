<?php

namespace potrans\commands;

use DeepL\DeepLClient;
use Gettext\Loader\PoLoader;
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
		'en-gb' => 'en-GB',
		'en-us' => 'en-US',
		'es-419' => 'es-419',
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
		$this->addOption('ignore', null, InputOption::VALUE_REQUIRED, 'Regular expression to ignore parts of the text', null)
			->addOption('pot', null, InputOption::VALUE_REQUIRED, 'POT file path for mapping translations', null)
			->addOption('apikey', null, InputOption::VALUE_REQUIRED, 'Deepl API Key');
	}

	protected function checkCredentials(InputInterface $input, string $dir): void {
		$this->loadEnv($dir);

		if (!$this->getApiKey($input)) {
			throw new InvalidOptionException('DeepL API Key is required. Set it in .env file or use --apikey option.');
		}
	}

	protected function createTranslator(InputInterface $input, string $dir): Translator {
		$pot = $input->getOption('pot');

		return new DeepLTranslator(
			new DeepLClient($this->getApiKey($input)),
			$pot ? (new PoLoader())->loadFile($this->resolvePath($pot, $dir)) : null,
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

	/**
	 * Get API key from .env or command line
	 */
	private function getApiKey(InputInterface $input): ?string {
		return $_ENV['DEEPL_API_KEY'] ?? $input->getOption('apikey');
	}

	public function getDescription(): string {
		return 'Translate PO file with DeepL Translator API';
	}
}

<?php

namespace potrans\commands;

use GuzzleHttp\Client;
use potrans\translator\LLMTranslator;
use potrans\translator\Translator;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

class LLMTranslatorCommand extends TranslatorCommand {

	protected const CACHE_NAMESPACE = 'llm';
	protected const SKIP_SAME_LANGUAGE = true;

	/** Models know any language, these are regional variants with a noticeable difference */
	protected const LANGUAGE_VARIANTS = [
		'de-at' => 'de-AT',
		'de-ch' => 'de-CH',
		'en-au' => 'en-AU',
		'en-ca' => 'en-CA',
		'en-gb' => 'en-GB',
		'en-us' => 'en-US',
		'es-419' => 'es-419',
		'es-ar' => 'es-AR',
		'es-es' => 'es-ES',
		'es-mx' => 'es-MX',
		'fr-ca' => 'fr-CA',
		'fr-ch' => 'fr-CH',
		'nl-be' => 'nl-BE',
		'pt-br' => 'pt-BR',
		'pt-pt' => 'pt-PT',
		'sr-cyrl' => 'sr-Cyrl',
		'sr-latn' => 'sr-Latn',
		'zh-cn' => 'zh-Hans',
		'zh-hans' => 'zh-Hans',
		'zh-hant' => 'zh-Hant',
		'zh-hk' => 'zh-HK',
		'zh-mo' => 'zh-Hant',
		'zh-tw' => 'zh-TW',
	];

	protected function configure(): void {
		parent::configure();
		$this->addSourceTextOptions();
		$this->addOption('url', null, InputOption::VALUE_REQUIRED, 'Base URL of OpenAI-compatible API, e.g. http://localhost:11434/v1')
			->addOption('model', null, InputOption::VALUE_REQUIRED, 'Name of the model')
			->addOption('apikey', null, InputOption::VALUE_REQUIRED, 'API key (not needed for local models)')
			->addOption('prompt', null, InputOption::VALUE_REQUIRED, 'Path to a file with extra instructions, e.g. tone or glossary');
	}

	protected function checkCredentials(InputInterface $input, string $dir): void {
		$this->loadEnv($dir);

		$this->getUrl($input);
		$this->getModel($input);
	}

	protected function createTranslator(InputInterface $input, string $dir): Translator {
		return new LLMTranslator(
			new Client(['timeout' => 300]), // local models can be slow
			$this->getUrl($input),
			$this->getModel($input),
			$this->getOptionOrEnv($input, 'apikey', 'LLM_API_KEY'),
			$this->loadPot($input, $dir),
			$input->getOption('ignore'),
			$this->loadPrompt($input, $dir)
		);
	}

	private function getUrl(InputInterface $input): string {
		return $this->getRequiredOptionOrEnv($input, 'url', 'LLM_API_URL', 'LLM url');
	}

	private function getModel(InputInterface $input): string {
		return $this->getRequiredOptionOrEnv($input, 'model', 'LLM_MODEL', 'LLM model');
	}

	private function loadPrompt(InputInterface $input, string $dir): ?string {
		if (!$input->getOption('prompt')) {
			return null;
		}

		$path = $this->resolvePath($input->getOption('prompt'), $dir);
		if (!is_file($path)) {
			throw new InvalidOptionException(sprintf('File with instructions "%s" not found', $path));
		}

		return $this->readFile($path);
	}

	protected function formatLanguage(string $language): string {
		$language = str_replace('_', '-', $language);
		return self::LANGUAGE_VARIANTS[strtolower($language)] ?? $language;
	}

	public function getDescription(): string {
		return 'Translate PO file with a large language model (OpenAI-compatible API)';
	}
}

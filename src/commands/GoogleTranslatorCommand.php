<?php

namespace potrans\commands;

use Google\Cloud\Translate\V3\Client\TranslationServiceClient;
use potrans\translator\GoogleTranslator;
use potrans\translator\Translator;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

class GoogleTranslatorCommand extends TranslatorCommand {

	protected const CACHE_NAMESPACE = 'google';

	/** Regional target languages supported by Google */
	protected const LANGUAGE_VARIANTS = [
		'fr-ca' => 'fr-CA',
		'fr-fr' => 'fr-FR',
		'pt-br' => 'pt-BR',
		'pt-pt' => 'pt-PT',
		'zh-cn' => 'zh-CN',
		'zh-hans' => 'zh-CN',
		'zh-hant' => 'zh-TW',
		'zh-hk' => 'zh-TW',
		'zh-mo' => 'zh-TW',
		'zh-tw' => 'zh-TW',
	];

	protected function configure(): void {
		parent::configure();
		$this->addOption('credentials', null, InputOption::VALUE_REQUIRED, 'Path to Google Credentials file', './credentials.json')
			->addOption('project', null, InputOption::VALUE_REQUIRED, 'Google Cloud Project ID <comment>[default: project_id from credentials.json]</comment>')
			->addOption('location', null, InputOption::VALUE_REQUIRED, 'Google Cloud Location', 'global');
	}

	protected function checkCredentials(InputInterface $input, string $dir): void {
		if (!is_file($input->getOption('credentials'))) {
			throw new InvalidOptionException('Missing credentials or API key');
		}
	}

	protected function createTranslator(InputInterface $input, string $dir): Translator {
		$credentials = $input->getOption('credentials');

		return new GoogleTranslator(
			new TranslationServiceClient([
				'credentials' => $credentials,
			]),
			$input->getOption('project') ?? $this->getProjectId($credentials),
			$input->getOption('location')
		);
	}

	private function getProjectId(string $credentials): string {
		return json_decode($this->readFile($credentials), true)['project_id']
			?? throw new InvalidOptionException(sprintf('Missing project_id in "%s", use --project option', $credentials));
	}

	public function getDescription(): string {
		return 'Translate PO file with Google Translator API';
	}
}

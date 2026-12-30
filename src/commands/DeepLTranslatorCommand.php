<?php

namespace potrans\commands;

use DeepL\DeepLClient;
use Gettext\Loader\PoLoader;
use potrans\PoTranslator;
use potrans\translator\DeepLTranslator;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use Dotenv\Dotenv;

class DeepLTranslatorCommand extends Command {

	use LanguageTrait;
	use OutputTrait;

	/** Regional target languages supported by DeepL */
	private const LANGUAGE_VARIANTS = [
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
		$this->addArgument('input', InputArgument::REQUIRED, 'Input PO file path')
			->addArgument('output', InputArgument::OPTIONAL, 'Output PO, MO files directory')
			->addOption('from', null, InputOption::VALUE_REQUIRED, 'Source language (default: en)', 'en')
			->addOption('to', null, InputOption::VALUE_REQUIRED, 'Target language (default: Language header or input file name)')
			->addOption('dir', null, InputOption::VALUE_REQUIRED, 'Root directory (default: current working directory)')
			->addOption('force', null, InputOption::VALUE_NONE, 'Force re-translate including translated sentences')
			->addOption('ignore', null, InputOption::VALUE_REQUIRED, 'Regular expression to ignore parts of the text', null)
			->addOption('only', null, InputOption::VALUE_NONE, 'Create only PO file, no MO file')
			->addOption('pot', null, InputOption::VALUE_REQUIRED, 'POT file path for mapping translations', null)
			->addOption('wait', null, InputOption::VALUE_REQUIRED, 'Wait between translations in milliseconds', false)
			->addOption('apikey', null, InputOption::VALUE_REQUIRED, 'Deepl API Key')
			->addOption('translator', null, InputOption::VALUE_OPTIONAL, 'Path to custom translator instance', null)
			->addOption('cache', null, InputOption::VALUE_NEGATABLE, 'Load from cache or not', true);
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$dir = $input->getOption('dir') ?? getcwd();

			// Load .env file if it exists
			if (file_exists($dir . '/.env')) {
				Dotenv::createImmutable($dir)->load();
			}

			// Input PO file
			$inputFile = $input->getArgument('input');
			if ($inputFile[0] !== '/') {
				$inputFile = $dir . '/' . $inputFile;
			}

			if (!file_exists($inputFile)) {
				throw new RuntimeException(sprintf('Input file "%s" not found', $inputFile));
			}

			// Output directory
			$outputDir = $input->getArgument('output') ?? dirname($inputFile);
			if ($outputDir[0] !== '/') {
				$outputDir = $dir . '/' . $outputDir;
			}
			$outputDir = $this->resolveOutputDir($outputDir, array_map(
				fn(string $extension) => pathinfo($inputFile, PATHINFO_FILENAME) . $extension,
				$input->getOption('only') ? ['.po'] : ['.po', '.mo']
			));

			// Input POT file
			$potTrans = null;
			if ($potFile = $input->getOption('pot')) {
				if ($potFile[0] !== '/') {
					$potFile = $dir . '/' . $potFile;
				}

				$potTrans = (new PoLoader())->loadFile($potFile);
			}

			// Get API key from .env or command line
			$apikey = $_ENV['DEEPL_API_KEY'] ?? $input->getOption('apikey');

			if (!$apikey) {
				throw new InvalidOptionException('DeepL API Key is required. Set it in .env file or use --apikey option.');
			}

			// Create new DeepL translator
			$customTranslatorPath = $input->getOption('translator');
			if ($customTranslatorPath && file_exists($customTranslatorPath)) {
				$translator = require_once $customTranslatorPath;

				if (!$translator instanceof \potrans\translator\Translator) {
					throw new InvalidOptionException('Invalid translator instance: ' . $customTranslatorPath);
				}
			} else {
				$translator = new DeepLTranslator(
					new DeepLClient($apikey),
					$potTrans,
					$input->getOption('ignore')
				);
			}

			// Setup caching
			$cache = $input->getOption('cache') ?
				new FilesystemAdapter('deepl', 3600, '.potrans/cache') :
				new NullAdapter();

			$potrans = new PoTranslator($translator, $cache);
			$translations = $potrans->loadFile($inputFile);

			// Read params
			$force = (bool) $input->getOption('force');
			$to = strtoupper((string) str_replace('_', '-', $input->getOption('to') ?? $this->detectLanguage($translations, $inputFile, (string) $input->getOption('from'), $output)));
			$from = strtoupper((string) $input->getOption('from'));
			$wait = (int) $input->getOption('wait');

			if($from === $to) {
				$output->writeln('<comment>Nothing to translate</comment>: source and target language are both ' . $to);
				return Command::SUCCESS;
			}

			$this->updateLanguageHeader($translations, $to);

			$to = match($to) {
				'EN' => 'EN-GB',
				'PT' => 'PT-PT',
				'NO' => 'NB',
				default => $to,
			};

			$lines = [
				'------------------------------',
				' PO trans translator',
				'------------------------------',
				'<comment>Input</comment>: ' . $inputFile,
				'<comment>Translate</comment>: from ' . $from . ' to ' . $to,
				'<comment>Output dir</comment>: ' . $outputDir,
			];

			if ($ignore = $input->getOption('ignore')) {
				$lines[] = '<comment>Ignore</comment>: ' . $ignore;
			}

			if ($output->isVeryVerbose()) {
				$lines[] = '<comment>Translating progress</comment>:';
			}

			// translator
			$output->writeln($lines);

			$progress = new ProgressBar($output, count($translations));

			$translated = 0; // counter
			$failure = null;
			try {
				foreach ($potrans->translate($from, $to, $force) as $sentence) {
					// verbose mode show everything
					if ($output->isVeryVerbose()) {
						$output->writeln(
							[
								'-------------------------------------------------------------------------',
								' > <info>' . $sentence->getOriginal() . '</info>',
								' > <comment>' . $sentence->getTranslation() . '</comment>',
							]
						);
					}

					// progress
					if (!$output->isVeryVerbose()) {
						$progress->advance();
					}

					$translated++;

					if ($wait > 0) usleep($wait * 1000); // milliseconds
				}
			} catch (Throwable $failure) {
				if ($translated === 0) {
					throw $failure;
				}
				// save finished sentences first
			}

			if (!$output->isVeryVerbose()) {
				$progress->finish();
				$output->writeln('');
			}

			$output->writeln('<comment>Translated :</comment> ' . $translated . ' sentences');

			// MO file output
			if(!$input->getOption('only')) {
				$moOutputFile = $outputDir . pathinfo($inputFile, PATHINFO_FILENAME) . '.mo';
				if ($output->isVeryVerbose()) {
					$output->writeln('<comment>Writing new MO File</comment>: ' . $moOutputFile);
				}
				$this->saveMoFile($potrans, $moOutputFile);
			}

			// PO file output
			$poOutputFile = $outputDir . pathinfo($inputFile, PATHINFO_FILENAME) . '.po';
			if ($output->isVeryVerbose()) {
				$output->writeln('<comment>Writing new PO File</comment>: ' . $poOutputFile);
			}
			$this->savePoFile($potrans, $poOutputFile);

			if ($failure) {
				$output->writeln('<comment>Translation is not complete, finished sentences were saved</comment>');
				throw $failure;
			}

			// done!
			$output->writeln('<info>DONE!</info>');

		} catch (Throwable $error) {
			$output->writeln(
				[
					'',
					sprintf("<error>ERROR: %s on %s at %s</error>", $error->getMessage(), $error->getFile(), $error->getLine()),
				]
			);
			return Command::FAILURE;
		}
		return Command::SUCCESS;
	}

	public function getDescription(): string {
		return 'Translate PO file with DeepL Translator API';
	}
}

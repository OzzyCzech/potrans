<?php

namespace potrans\commands;

use Dotenv\Dotenv;
use Gettext\Loader\PoLoader;
use Gettext\Translations;
use potrans\PoTranslator;
use potrans\translator\Translator;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Base for commands which translate PO file with a translation service
 */
abstract class TranslatorCommand extends Command {

	use LanguageTrait;

	/** @var array<string, string> lowercase regional locales with language codes supported by the service */
	protected const LANGUAGE_VARIANTS = [];

	/** Cache directory of the service, independent of the command name */
	protected const CACHE_NAMESPACE = '';

	/** End without writing files when source and target language are the same */
	protected const SKIP_SAME_LANGUAGE = false;

	/**
	 * Create translator of the service, not called when a custom translator is used
	 */
	abstract protected function createTranslator(InputInterface $input, string $dir): Translator;

	/**
	 * Check credentials before a translator is created, including a custom one
	 */
	protected function checkCredentials(InputInterface $input, string $dir): void {
	}

	/**
	 * Convert language from options or PO file to the format used by the service
	 */
	protected function formatLanguage(string $language): string {
		return $language;
	}

	/**
	 * Replace target language which the service supports only as a source
	 */
	protected function mapTargetLanguage(string $language): string {
		return $language;
	}

	protected function configure(): void {
		$this->addArgument('input', InputArgument::REQUIRED, 'Input PO file path')
			->addArgument('output', InputArgument::OPTIONAL, 'Output PO, MO files directory')
			->addOption('from', null, InputOption::VALUE_REQUIRED, 'Source language (default: en)', 'en')
			->addOption('to', null, InputOption::VALUE_REQUIRED, 'Target language (default: Language header or input file name)')
			->addOption('dir', null, InputOption::VALUE_REQUIRED, 'Root directory (default: current working directory)')
			->addOption('force', null, InputOption::VALUE_NONE, 'Force re-translate including translated sentences')
			->addOption('only', null, InputOption::VALUE_NONE, 'Create only PO file, no MO file')
			->addOption('wait', null, InputOption::VALUE_REQUIRED, 'Wait between translations in milliseconds', false)
			->addOption('translator', null, InputOption::VALUE_OPTIONAL, 'Path to custom translator instance', null)
			->addOption('cache', null, InputOption::VALUE_NEGATABLE, 'Load from cache or not', true);
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$dir = $input->getOption('dir') ?? getcwd();

			$inputFile = $this->resolvePath($input->getArgument('input'), $dir);
			if (!file_exists($inputFile)) {
				throw new RuntimeException(sprintf('Input file "%s" not found', $inputFile));
			}

			$name = pathinfo($inputFile, PATHINFO_FILENAME);
			$outputDir = $this->resolveOutputDir(
				$this->resolvePath($input->getArgument('output') ?? dirname($inputFile), $dir),
				$input->getOption('only') ? [$name . '.po'] : [$name . '.po', $name . '.mo']
			);

			$this->checkCredentials($input, $dir);
			$translator = $this->loadCustomTranslator($input, $output) ?? $this->createTranslator($input, $dir);

			$cache = $input->getOption('cache') ?
				new FilesystemAdapter(static::CACHE_NAMESPACE, 3600, '.potrans/cache') :
				new NullAdapter();

			$potrans = new PoTranslator($translator, $cache);
			$translations = $potrans->loadFile($inputFile);

			$from = (string) $input->getOption('from');
			$to = $this->formatLanguage($input->getOption('to') ?? $this->detectLanguage($translations, $inputFile, $from, $output));
			$from = $this->formatLanguage($from);

			if (static::SKIP_SAME_LANGUAGE && $from === $to) {
				$output->writeln('<comment>Nothing to translate</comment>: source and target language are both ' . $to);
				return Command::SUCCESS;
			}

			$this->updateLanguageHeader($translations, $to);
			$to = $this->mapTargetLanguage($to);

			$lines = [
				'------------------------------',
				' PO trans translator',
				'------------------------------',
				'<comment>Input</comment>: ' . $inputFile,
				'<comment>Translate</comment>: from ' . $from . ' to ' . $to,
				'<comment>Output dir</comment>: ' . $outputDir,
			];

			if ($input->hasOption('ignore') && $input->getOption('ignore')) {
				$lines[] = '<comment>Ignore</comment>: ' . $input->getOption('ignore');
			}

			if ($output->isVeryVerbose()) {
				$lines[] = '<comment>Translating progress</comment>:';
			}

			$output->writeln($lines);

			$failure = $this->translate(
				$potrans->translate($from, $to, (bool) $input->getOption('force')),
				count($translations),
				(int) $input->getOption('wait'),
				$output
			);

			foreach ($potrans->getSkipped() as [$sentence, $reason]) {
				$output->writeln(sprintf(
					'<comment>Skipped</comment>: "%s", %s',
					OutputFormatter::escape($sentence->getOriginal()),
					OutputFormatter::escape($reason)
				));
			}

			if (!$input->getOption('only')) {
				$this->saveMoFile($potrans, $outputDir . $name . '.mo', $output);
			}
			$this->savePoFile($potrans, $outputDir . $name . '.po', $output);

			if ($failure) {
				$output->writeln('<comment>Translation is not complete, finished sentences were saved</comment>');
				throw $failure;
			}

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

	/**
	 * Translate sentences and show progress
	 *
	 * @param iterable<\Gettext\Translation> $sentences
	 * @return Throwable|null error which stopped the translation after some sentences were finished
	 * @throws Throwable when nothing was translated
	 */
	private function translate(iterable $sentences, int $count, int $wait, OutputInterface $output): ?Throwable {
		$progress = new ProgressBar($output, $count);
		$translated = 0;
		$failure = null;

		try {
			foreach ($sentences as $sentence) {
				if ($output->isVeryVerbose()) {
					$output->writeln(
						[
							'-------------------------------------------------------------------------',
							' > <info>' . $sentence->getOriginal() . '</info>',
							' > <comment>' . $sentence->getTranslation() . '</comment>',
							...array_map(fn(string $translation) => " > <comment>$translation</comment>", $sentence->getPluralTranslations()),
						]
					);
				} else {
					$progress->advance();
				}

				$translated++;

				if ($wait > 0) usleep($wait * 1000); // milliseconds
			}
		} catch (Throwable $failure) {
			if ($translated === 0) {
				throw $failure;
			}
		}

		if (!$output->isVeryVerbose()) {
			$progress->finish();
			$output->writeln('');
		}

		$output->writeln('<comment>Translated :</comment> ' . $translated . ' sentences');

		return $failure;
	}

	/**
	 * Load variables from .env file if it exists
	 */
	protected function loadEnv(string $dir): void {
		if (file_exists($dir . '/.env')) {
			Dotenv::createImmutable($dir)->load();
		}
	}

	/**
	 * Get value from command line, environment or .env, $_ENV can be empty depending on variables_order
	 */
	protected function getOptionOrEnv(InputInterface $input, string $option, string $variable): ?string {
		return $input->getOption($option) ?: $_ENV[$variable] ?? $_SERVER[$variable] ?? null;
	}

	/**
	 * Get value from command line, environment or .env, which must be set
	 *
	 * @param string $name name of the value for the error message
	 */
	protected function getRequiredOptionOrEnv(InputInterface $input, string $option, string $variable, string $name): string {
		return $this->getOptionOrEnv($input, $option, $variable)
			?: throw new InvalidOptionException(sprintf('%s is required. Use --%s option or set %s in the environment or .env file.', $name, $option, $variable));
	}

	/**
	 * Read file from an option
	 */
	protected function readFile(string $path): string {
		$content = @file_get_contents($path);
		if ($content === false) {
			throw new InvalidOptionException(sprintf('Unable to read file "%s"', $path));
		}

		return $content;
	}

	/**
	 * Add options of translators which use SourceTextTrait
	 */
	protected function addSourceTextOptions(): void {
		$this->addOption('ignore', null, InputOption::VALUE_REQUIRED, 'Regular expression to ignore parts of the text', null)
			->addOption('pot', null, InputOption::VALUE_REQUIRED, 'POT file path for mapping translations', null);
	}

	/**
	 * Load POT file from the --pot option
	 */
	protected function loadPot(InputInterface $input, string $dir): ?Translations {
		$pot = $input->getOption('pot');
		return $pot ? (new PoLoader())->loadFile($this->resolvePath($pot, $dir)) : null;
	}

	/**
	 * Return absolute path, relative one is resolved from the root directory
	 */
	protected function resolvePath(string $path, string $dir): string {
		return str_starts_with($path, '/') ? $path : $dir . '/' . $path;
	}

	/**
	 * Load translator from the file in --translator option, the file can use $input and $output variables
	 */
	private function loadCustomTranslator(InputInterface $input, OutputInterface $output): ?Translator {
		$path = $input->getOption('translator');
		if (!$path) {
			return null;
		}

		if (!is_file($path)) {
			throw new InvalidOptionException(sprintf('Custom translator "%s" not found', $path));
		}

		$translator = require_once $path;
		if (!$translator instanceof Translator) {
			throw new InvalidOptionException('Invalid translator instance: ' . $path);
		}

		return $translator;
	}

	/**
	 * Return absolute path of existing directory with trailing separator and check that output files can be written
	 *
	 * @param string[] $files names of output files
	 */
	private function resolveOutputDir(string $outputDir, array $files): string {
		$path = realpath($outputDir);
		if ($path === false || !is_dir($path)) {
			throw new InvalidOptionException(sprintf('Output directory "%s" not found', $outputDir));
		}

		$path = rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
		foreach ($files as $file) {
			// existing file can be writable even in a read-only directory
			if (!is_writable(file_exists($path . $file) ? $path . $file : $path)) {
				throw new InvalidOptionException(sprintf('Output file "%s" is not writable', $path . $file));
			}
		}

		return $path;
	}

	private function saveMoFile(PoTranslator $potrans, string $filename, OutputInterface $output): void {
		if ($output->isVeryVerbose()) {
			$output->writeln('<comment>Writing new MO File</comment>: ' . $filename);
		}

		if (!@$potrans->saveMoFile($filename)) {
			throw new RuntimeException(sprintf('Unable to write MO file "%s"', $filename));
		}
	}

	private function savePoFile(PoTranslator $potrans, string $filename, OutputInterface $output): void {
		if ($output->isVeryVerbose()) {
			$output->writeln('<comment>Writing new PO File</comment>: ' . $filename);
		}

		if (!@$potrans->savePoFile($filename)) {
			throw new RuntimeException(sprintf('Unable to write PO file "%s"', $filename));
		}
	}
}

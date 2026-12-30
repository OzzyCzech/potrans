<?php declare(strict_types=1);

use potrans\commands\AzureTranslatorCommand;
use potrans\commands\DeepLTranslatorCommand;
use potrans\commands\GoogleTranslatorCommand;
use potrans\commands\LLMTranslatorCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tester\Assert;
use Tester\Helpers;

require __DIR__ . '/bootstrap.php';

// Do not depend on the API key from the environment
unset($_ENV['DEEPL_API_KEY'], $_SERVER['DEEPL_API_KEY'], $_ENV['AZURE_TRANSLATOR_KEY'], $_SERVER['AZURE_TRANSLATOR_KEY']);

unset($_ENV['LLM_API_URL'], $_SERVER['LLM_API_URL'], $_ENV['LLM_MODEL'], $_SERVER['LLM_MODEL']);

// Own directory, tests run in parallel
define('COMMANDS_DIR', TEMP_DIR . '/commands');
@mkdir(COMMANDS_DIR);
Helpers::purge(COMMANDS_DIR);

const PO_FILE = <<<'PO'
	msgid ""
	msgstr ""
	"Content-Type: text/plain; charset=UTF-8\n"

	msgid "Hello"
	msgstr ""
	PO;


/**
 * Run command with a fake translator which returns "[from>to] original"
 */
function run(string $name, string $input, array $options = [], ?string $commandName = null): CommandTester {
	$dir = dirname($input);
	file_put_contents($dir . '/credentials.json', '{"project_id": "test"}');

	// Commands load translator with require_once, so every run needs its own file
	$translator = $dir . '/' . uniqid('translator', true) . '.php';
	file_put_contents($translator, <<<'PHP'
		<?php
		return new class extends \potrans\translator\TranslatorAbstract {
			public function getTranslation(\Gettext\Translation $sentence): string {
				if ($sentence->getOriginal() === 'Fail') {
					throw new \RuntimeException('Service unavailable');
				}
				if ($sentence->getOriginal() === 'Skip <b>') {
					throw new \potrans\translator\InvalidTranslationException('HTML tags must be "<b>"');
				}
				return "[$this->from>$this->to] " . $sentence->getOriginal();
			}
		};
		PHP);

	$command = match ($name) {
		'azure' => new AzureTranslatorCommand($commandName ?? $name),
		'deepl' => new DeepLTranslatorCommand($commandName ?? $name),
		'google' => new GoogleTranslatorCommand($commandName ?? $name),
		'llm' => new LLMTranslatorCommand($commandName ?? $name),
	};
	$tester = new CommandTester($command);
	$tester->execute($options + [
		'input' => $input,
		'--dir' => $dir,
		'--translator' => $translator,
		'--no-cache' => true,
	] + match ($name) {
		'google' => ['--credentials' => $dir . '/credentials.json'],
		'llm' => ['--url' => 'http://localhost/v1', '--model' => 'test'],
		default => ['--apikey' => 'test'],
	});

	return $tester;
}

/**
 * Create PO file in a new directory
 */
function createPo(string $filename = 'cs.po', string $content = PO_FILE): string {
	$dir = COMMANDS_DIR . '/' . uniqid('', true);
	mkdir($dir);
	file_put_contents($dir . '/' . $filename, $content);
	return $dir . '/' . $filename;
}


foreach (['deepl', 'google', 'azure', 'llm'] as $name) {

	test("$name: writes PO and MO files", function () use ($name) {
		$input = createPo();
		mkdir(dirname($input) . '/out');
		$tester = run($name, $input, ['output' => 'out', '--to' => 'cs']);

		Assert::same(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
		Assert::contains('] Hello"', file_get_contents(dirname($input) . '/out/cs.po'));
		Assert::true(is_file(dirname($input) . '/out/cs.mo'));
	});


	test("$name: missing output directory fails before translating", function () use ($name) {
		$tester = run($name, createPo(), ['output' => 'missing', '--to' => 'cs']);

		Assert::same(Command::FAILURE, $tester->getStatusCode());
		Assert::match('%A%Output directory "%a%missing" not found%A%', $tester->getDisplay());
		Assert::notContains('Translated', $tester->getDisplay());
	});


	test("$name: failed write is reported as an error", function () use ($name) {
		$input = createPo();
		mkdir(dirname($input) . '/out/cs.po', recursive: true); // directory in place of the output file
		$tester = run($name, $input, ['output' => 'out', '--to' => 'cs']);

		Assert::same(Command::FAILURE, $tester->getStatusCode());
		Assert::contains('Unable to write PO file', $tester->getDisplay());
		Assert::notContains('DONE!', $tester->getDisplay());
	});
}


test('target language is detected from the header and the file name', function () {
	$detect = function (string $name, string $filename, ?string $header = null): string {
		$content = $header === null ? PO_FILE : "msgid \"\"\nmsgstr \"\"\n\"Language: $header\\n\"\n\nmsgid \"Hello\"\nmsgstr \"\"\n";
		$input = createPo($filename, $content);
		$tester = run($name, $input);
		Assert::same(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
		preg_match('/>(\S+)\] Hello/', file_get_contents($input), $match);
		return $match[1];
	};

	Assert::same('CS', $detect('deepl', 'cs.po'));
	Assert::same('CS', $detect('deepl', 'cs_CZ.po'));
	Assert::same('CS', $detect('deepl', 'example-cs_CZ.po'));
	Assert::same('CS', $detect('deepl', 'messages.po', 'cs_CZ'));
	Assert::same('DE', $detect('deepl', 'cs.po', 'de'));
	Assert::same('PT-BR', $detect('deepl', 'pt_BR.po', 'pt'));
	Assert::same('PT-PT', $detect('deepl', 'pt.po'));
	Assert::same('EN-GB', $detect('deepl', 'messages.po', 'en_GB.UTF-8'));
	Assert::same('ZH-HANS', $detect('deepl', 'zh_CN.po'));
	Assert::same('NB', $detect('deepl', 'nb_NO.po'));
	Assert::same('FR-CA', $detect('deepl', 'fr_CA.po'));
	Assert::same('DE-CH', $detect('deepl', 'de_CH.po'));
	Assert::same('DE', $detect('deepl', 'de_AT.po'));
	Assert::same('ZH-HANT', $detect('deepl', 'zh_MO.po'));

	Assert::same('cs', $detect('google', 'example-cs_CZ.po'));
	Assert::same('pt-BR', $detect('google', 'pt_BR.po'));
	Assert::same('zh-TW', $detect('google', 'messages.po', 'zh_Hant_TW'));

	Assert::same('cs', $detect('azure', 'example-cs_CZ.po'));
	Assert::same('pt-BR', $detect('azure', 'pt_BR.po'));
	Assert::same('zh-Hans', $detect('azure', 'zh_CN.po'));
	Assert::same('zh-Hant', $detect('azure', 'messages.po', 'zh_Hant_TW'));
	Assert::same('sr-Latn', $detect('azure', 'messages.po', 'sr_Latn_RS'));
	Assert::same('es-MX', $detect('azure', 'es_MX.po'));
	Assert::same('de', $detect('azure', 'de_AT.po'));

	Assert::same('cs', $detect('llm', 'example-cs_CZ.po'));
	Assert::same('de-AT', $detect('llm', 'de_AT.po'));
	Assert::same('zh-Hans', $detect('llm', 'zh_CN.po'));
});


test('--to has priority over detected language', function () {
	$input = createPo('de.po');
	run('google', $input, ['--to' => 'cs']);

	Assert::contains('[en>cs] Hello', file_get_contents($input));
});


foreach (['deepl', 'google', 'azure', 'llm'] as $name) {
	test("$name: unknown target language is reported", function () use ($name) {
		$tester = run($name, createPo('messages.po'));

		Assert::same(Command::FAILURE, $tester->getStatusCode());
		Assert::contains('Unable to detect target language', $tester->getDisplay());
	});
}


foreach (['deepl', 'google', 'azure', 'llm'] as $name) {
	test("$name: --wait is in milliseconds", function () use ($name) {
		$start = hrtime(true);
		run($name, createPo(), ['--wait' => '100']);

		Assert::true(hrtime(true) - $start >= 100_000_000);
	});
}


/**
 * PO file with Language header
 */
function poWithLanguage(string $language): string {
	return "msgid \"\"\nmsgstr \"\"\n\"Language: $language\\n\"\n\nmsgid \"Hello\"\nmsgstr \"\"\n";
}


test('target language is detected from file names with a prefix', function () {
	$expected = [
		'app-cs.po' => 'cs',
		'app-cs_CZ.po' => 'cs',
		'app.cs.po' => 'cs',
		'my-blog-cs.po' => 'cs',
		'web_pt_BR.po' => 'pt-BR',
		'pt-br.po' => 'pt-BR',
		'fil.po' => 'fil',
		'zh_MO.po' => 'zh-TW',
	];
	foreach ($expected as $filename => $language) {
		$input = createPo($filename);
		run('google', $input);
		Assert::contains("[en>$language] Hello", file_get_contents($input), $filename);
	}

	foreach (['app.po', 'my-shop.po'] as $filename) {
		Assert::contains('Unable to detect target language', run('google', createPo($filename))->getDisplay(), $filename);
	}
});


test('file name is used when the header contains the source language', function () {
	$input = createPo('cs.po', poWithLanguage('en'));
	run('deepl', $input);

	Assert::contains('[EN>CS] Hello', file_get_contents($input));
	Assert::contains('"Language: cs\n"', file_get_contents($input));
});


test('same source and target language is reported', function () {
	$tester = run('deepl', createPo('en.po'));

	Assert::same(Command::SUCCESS, $tester->getStatusCode());
	Assert::contains('Nothing to translate', $tester->getDisplay());
});


test('Language header is updated to the target language', function () {
	$header = function (string $name, string $language, string $to): string {
		$input = createPo('messages.po', poWithLanguage($language));
		run($name, $input, ['--to' => $to]);
		preg_match('/Language: (\S+)\\\\n/', file_get_contents($input), $match);
		return $match[1];
	};

	Assert::same('de', $header('deepl', 'cs', 'de'));
	Assert::same('de', $header('google', 'cs', 'de'));
	Assert::same('pt_BR', $header('deepl', 'pt', 'pt-BR'));
	Assert::same('cs_CZ', $header('deepl', 'cs_CZ', 'cs')); // equivalent header is kept
	Assert::same('zh_TW', $header('deepl', 'zh_TW', 'zh-Hant'));
	Assert::same('pt', $header('deepl', 'pt', 'pt'));
	Assert::same('pt_BR', $header('azure', 'de', 'pt_BR'));
	Assert::same('zh_CN', $header('azure', 'zh_CN', 'zh_CN'));
});


test('different languages in the header and the file name are reported', function () {
	Assert::contains('does not match the file name', run('deepl', createPo('de.po', poWithLanguage('cs')))->getDisplay());
	Assert::notContains('does not match', run('deepl', createPo('cs_CZ.po', poWithLanguage('cs')))->getDisplay());
});


foreach (['deepl', 'google', 'azure', 'llm'] as $name) {

	test("$name: finished sentences are saved when translation fails", function () use ($name) {
		$input = createPo('cs.po', PO_FILE . "\n\nmsgid \"Fail\"\nmsgstr \"\"\n");
		$tester = run($name, $input);

		Assert::same(Command::FAILURE, $tester->getStatusCode());
		Assert::contains('Service unavailable', $tester->getDisplay());
		Assert::contains('finished sentences were saved', $tester->getDisplay());
		Assert::notContains('DONE!', $tester->getDisplay());
		Assert::contains('] Hello"', file_get_contents($input));
		Assert::true(is_file(dirname($input) . '/cs.mo'));
	});


	test("$name: writable files in a read-only directory are updated", function () use ($name) {
		$input = createPo();
		$dir = dirname($input) . '/out';
		mkdir($dir);
		touch("$dir/cs.po");
		chmod($dir, 0555);
		try {
			$missing = run($name, $input, ['output' => 'out']);
			$only = run($name, $input, ['output' => 'out', '--only' => true]);
		} finally {
			chmod($dir, 0755);
		}

		Assert::same(Command::FAILURE, $missing->getStatusCode()); // MO file cannot be created
		Assert::contains('is not writable', $missing->getDisplay());
		Assert::same(Command::SUCCESS, $only->getStatusCode(), $only->getDisplay());
		Assert::contains('] Hello"', file_get_contents("$dir/cs.po"));
	});
}


test('sentences without a valid translation are reported and left untranslated', function () {
	$input = createPo('cs.po', "msgid \"Skip <b>\"\nmsgstr \"\"\n\nmsgid \"Hello\"\nmsgstr \"\"\n");
	$tester = run('llm', $input);

	Assert::same(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
	Assert::contains('Skipped: "Skip <b>", HTML tags must be "<b>"', $tester->getDisplay());
	Assert::contains('1 sentences', $tester->getDisplay());
	Assert::contains("msgid \"Skip <b>\"\nmsgstr \"\"", file_get_contents($input));
	Assert::contains('[en>cs] Hello', file_get_contents($input));
});


test('missing credentials are reported', function () {

	Assert::contains('DeepL API Key is required', run('deepl', createPo(), ['--apikey' => ''])->getDisplay());
	Assert::contains('Azure Translator key is required', run('azure', createPo(), ['--apikey' => ''])->getDisplay());
	Assert::contains('LLM url is required', run('llm', createPo(), ['--url' => ''])->getDisplay());
	Assert::contains('LLM model is required', run('llm', createPo(), ['--model' => ''])->getDisplay());
	Assert::contains('Missing credentials', run('google', createPo(), ['--credentials' => '/missing.json'])->getDisplay());
});


test('DeepL API key is loaded from .env in the root directory', function () {
	$input = createPo();
	file_put_contents(dirname($input) . '/.env', 'DEEPL_API_KEY=from-env');
	$tester = run('deepl', $input, ['--apikey' => '']);
	unset($_ENV['DEEPL_API_KEY'], $_SERVER['DEEPL_API_KEY']);

	Assert::same(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
});


test('example of a custom translator can be loaded', function () {
	$input = createPo('cs.po', "msgid \"Hello\"\nmsgstr \"Ahoj\"\n"); // nothing to translate, API is not called
	$tester = run('deepl', $input, ['--translator' => __DIR__ . '/../examples/DeepLTranslatorEscaped.php']);

	Assert::same(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
});


test('google writes files for the same source and target language', function () {
	$input = createPo('en.po', "msgid \"Hello\"\nmsgstr \"Hello\"\n");
	mkdir(dirname($input) . '/out');
	$tester = run('google', $input, ['output' => 'out']);

	Assert::same(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
	Assert::true(is_file(dirname($input) . '/out/en.mo'));
});


foreach (['deepl', 'google', 'azure', 'llm'] as $name) {

	test("$name: missing custom translator is reported", function () use ($name) {
		$tester = run($name, createPo(), ['--translator' => '/missing.php']);

		Assert::same(Command::FAILURE, $tester->getStatusCode());
		Assert::contains('Custom translator "/missing.php" not found', $tester->getDisplay());
	});


	test("$name: cache does not depend on the command name", function () use ($name) {
		$input = createPo();
		$cwd = getcwd();
		chdir(dirname($input)); // cache is stored in the current directory
		try {
			$tester = run($name, $input, ['--no-cache' => false, '--cache' => true], "i18n:$name");
		} finally {
			chdir($cwd);
		}

		Assert::same(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
		Assert::true(is_dir(dirname($input) . "/.potrans/cache/$name"));
	});
}


test('Plural-Forms header is changed with the language', function () {
	$header = function (string $language, string $to): string {
		$content = "msgid \"\"\nmsgstr \"\"\n\"Language: $language\\n\"\n\"Plural-Forms: nplurals=2; plural=n != 1;\\n\"\n\nmsgid \"Hello\"\nmsgstr \"\"\n";
		$input = createPo('messages.po', $content);
		run('google', $input, ['--to' => $to]);
		return file_get_contents($input);
	};

	Assert::contains('"Plural-Forms: nplurals=3;', $header('de', 'cs'));
	Assert::contains('"Plural-Forms: nplurals=2; plural=n != 1;', $header('cs', 'cs')); // existing header is kept
	Assert::contains('"Plural-Forms: nplurals=2; plural=n != 1;', $header('de_AT', 'de'));
	Assert::notContains('Plural-Forms', $header('de', 'xx'));
});


foreach (['deepl', 'google', 'azure', 'llm'] as $name) {
	test("$name: all plural forms are written to PO and MO files", function () use ($name) {
		$input = createPo('cs.po', "msgid \"%d file\"\nmsgid_plural \"%d files\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n");
		run($name, $input);

		$content = file_get_contents($input);
		Assert::match('%A%msgstr[0] "%a%] %d file"%A%msgstr[1] "%a%] %d files"%A%msgstr[2] "%a%] %d files"%A%', $content);
		Assert::contains("%d file\0%d files", file_get_contents(dirname($input) . '/cs.mo'));
	});
}


test('google credentials without a project are reported', function () {
	$input = createPo();
	$credentials = dirname($input) . '/empty.json';
	file_put_contents($credentials, '{"type": "authorized_user", "client_id": "a", "client_secret": "b", "refresh_token": "c"}');
	$tester = run('google', $input, ['--credentials' => $credentials, '--translator' => null]);

	Assert::same(Command::FAILURE, $tester->getStatusCode());
	Assert::contains('Missing project_id', $tester->getDisplay());
});

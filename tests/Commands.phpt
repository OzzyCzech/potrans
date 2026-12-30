<?php declare(strict_types=1);

use potrans\commands\DeepLTranslatorCommand;
use potrans\commands\GoogleTranslatorCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tester\Assert;
use Tester\Helpers;

require __DIR__ . '/bootstrap.php';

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
function run(string $name, string $input, array $options = []): CommandTester {
	$dir = dirname($input);
	file_put_contents($dir . '/credentials.json', '{"project_id": "test"}');

	// Commands load translator with require_once, so every run needs its own file
	$translator = $dir . '/' . uniqid('translator', true) . '.php';
	file_put_contents($translator, <<<'PHP'
		<?php
		return new class extends \potrans\translator\TranslatorAbstract {
			public function getTranslation(\Gettext\Translation $sentence): string {
				return "[$this->from>$this->to] " . $sentence->getOriginal();
			}
		};
		PHP);

	$command = $name === 'google' ? new GoogleTranslatorCommand('google') : new DeepLTranslatorCommand('deepl');
	$tester = new CommandTester($command);
	$tester->execute($options + [
		'input' => $input,
		'--dir' => $dir,
		'--translator' => $translator,
		'--no-cache' => true,
	] + ($name === 'google' ? ['--credentials' => $dir . '/credentials.json'] : ['--apikey' => 'test']));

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


foreach (['deepl', 'google'] as $name) {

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
	Assert::same('EN-GB', $detect('deepl', 'cs.po', 'en_GB.UTF-8'));
	Assert::same('ZH-HANS', $detect('deepl', 'zh_CN.po'));
	Assert::same('NB', $detect('deepl', 'nb_NO.po'));

	Assert::same('cs', $detect('google', 'example-cs_CZ.po'));
	Assert::same('pt-BR', $detect('google', 'pt_BR.po'));
	Assert::same('zh-TW', $detect('google', 'messages.po', 'zh_Hant_TW'));
});


test('--to has priority over detected language', function () {
	$input = createPo('de.po');
	run('google', $input, ['--to' => 'cs']);

	Assert::contains('[en>cs] Hello', file_get_contents($input));
});


foreach (['deepl', 'google'] as $name) {
	test("$name: unknown target language is reported", function () use ($name) {
		$tester = run($name, createPo('messages.po'));

		Assert::same(Command::FAILURE, $tester->getStatusCode());
		Assert::contains('Unable to detect target language', $tester->getDisplay());
	});
}


foreach (['deepl', 'google'] as $name) {
	test("$name: --wait is in milliseconds", function () use ($name) {
		$start = hrtime(true);
		run($name, createPo(), ['--wait' => '100']);

		Assert::true(hrtime(true) - $start >= 100_000_000);
	});
}

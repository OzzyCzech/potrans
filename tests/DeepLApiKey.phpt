<?php declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/bootstrap.php';

// Own directory, tests run in parallel
define('API_KEY_DIR', TEMP_DIR . '/api-key');
@mkdir(API_KEY_DIR);


/**
 * Run bin/potrans in a new process and return its output with the API key used by the command
 */
function runDeepL(?string $option, ?string $environment, ?string $dotenv, string $variablesOrder = 'GPCS'): string {
	$dir = API_KEY_DIR . '/' . uniqid('', true);
	mkdir($dir);
	file_put_contents("$dir/cs.po", "msgid \"Hello\"\nmsgstr \"\"\n");
	// Fake client which returns its API key as a translation
	file_put_contents("$dir/prepend.php", <<<'PHP'
		<?php
		namespace DeepL;
		class DeepLClient {
			public function __construct(private string $key) {}
			public function translateText() { return (object) ['text' => "key: $this->key"]; }
		}
		PHP);
	if ($dotenv !== null) {
		file_put_contents("$dir/.env", "DEEPL_API_KEY=$dotenv\n");
	}

	$env = getenv();
	unset($env['DEEPL_API_KEY']);
	if ($environment !== null) {
		$env['DEEPL_API_KEY'] = $environment;
	}

	$command = [
		PHP_BINARY, '-d', "variables_order=$variablesOrder", '-d', "auto_prepend_file=$dir/prepend.php",
		__DIR__ . '/../bin/potrans', 'deepl', 'cs.po', "--dir=$dir", '--no-cache', '-vv',
	];
	if ($option !== null) {
		$command[] = "--apikey=$option";
	}

	$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $dir, $env);
	$output = stream_get_contents($pipes[1]);
	proc_close($process);

	return $output;
}


test('exported key is used regardless of variables_order', function () {
	foreach (['GPCS', 'EGPCS'] as $order) {
		Assert::contains('key: exported', runDeepL(null, 'exported', null, $order), $order);
	}
});


test('key is loaded from .env', function () {
	Assert::contains('key: dotenv', runDeepL(null, null, 'dotenv'));
});


test('exported key has priority over .env', function () {
	Assert::contains('key: exported', runDeepL(null, 'exported', 'dotenv'));
});


test('--apikey has priority over everything', function () {
	Assert::contains('key: option', runDeepL('option', 'exported', 'dotenv'));
	Assert::contains('key: option', runDeepL('option', null, 'dotenv'));
});


test('missing key is reported', function () {
	Assert::contains('DeepL API Key is required', runDeepL(null, null, null));
});

<?php declare(strict_types=1);

use Gettext\Translation;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use potrans\translator\InvalidTranslationException;
use potrans\translator\LLMTranslator;
use potrans\translator\RateLimitException;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';


/**
 * Translate sentence with mocked answers of the model
 *
 * @param array<string|Response> $answers
 * @param array $requests sent requests
 */
function translate(string|Translation $sentence, array $answers, ?array &$requests = null, ...$options): string {
	$responses = array_map(fn($answer) => $answer instanceof Response ? $answer : new Response(200, [], json_encode([
		'choices' => [['message' => ['role' => 'assistant', 'content' => $answer], 'finish_reason' => 'stop']],
	])), $answers);

	$requests = [];
	$stack = HandlerStack::create(new MockHandler($responses));
	$stack->push(Middleware::history($requests));
	$options += ['url' => 'http://localhost:11434/v1/', 'model' => 'test-model'];

	return (new LLMTranslator(new Client(['handler' => $stack]), ...$options))
		->from('en')->to('cs')
		->getTranslation(is_string($sentence) ? Translation::create(null, $sentence) : $sentence);
}

function body(array $request): array {
	return json_decode((string) $request['request']->getBody(), true);
}

/**
 * Check that the answer is refused in all attempts
 */
function assertInvalid(string $text, string $answer, string $message, ...$options): void {
	$requests = [];
	Assert::exception(
		function () use ($text, $answer, &$requests, $options) {
			translate($text, [$answer, $answer, $answer], $requests, ...$options);
		},
		InvalidTranslationException::class,
		$message,
	);
	Assert::count(3, $requests);
}


test('text is sent to chat completions', function () {
	Assert::same('Ahoj', translate('Hello', ['Ahoj'], $requests));

	$request = $requests[0]['request'];
	Assert::same('http://localhost:11434/v1/chat/completions', (string) $request->getUri());
	Assert::false($request->hasHeader('Authorization'));

	$body = body($requests[0]);
	Assert::same('test-model', $body['model']);
	Assert::same(['system', 'user'], array_column($body['messages'], 'role'));
	Assert::contains('from English (en) to Czech (cs)', $body['messages'][0]['content']);
	Assert::same('Hello', $body['messages'][1]['content']);
});


test('API key is sent when it is set', function () {
	translate('Hello', ['Ahoj'], $requests, apiKey: 'secret');
	Assert::same('Bearer secret', $requests[0]['request']->getHeaderLine('Authorization'));
});


test('context, comments, instructions and ignored parts are in the prompt', function () {
	$sentence = Translation::create('menu verb', 'Open ACME');
	$sentence->getExtractedComments()->add('Button in the toolbar');
	translate($sentence, ['Otevřít ACME'], $requests, regex: 'ACME', instructions: "Be formal.\n");

	$prompt = body($requests[0])['messages'][0]['content'];
	foreach (['menu verb', 'Button in the toolbar', 'Be formal.', "without any change:\nACME"] as $text) {
		Assert::contains($text, $prompt);
	}
});


test('invalid translation is sent back with the problem', function () {
	Assert::same('Ahoj %s', translate('Hello %s', ['Ahoj', 'Ahoj %s'], $requests));

	$messages = body($requests[1])['messages'];
	Assert::same(['system', 'user', 'assistant', 'user'], array_column($messages, 'role'));
	Assert::same('Ahoj', $messages[2]['content']);
	Assert::contains('placeholders must be "%s", not ""', $messages[3]['content']);
});


test('changed placeholders are refused', function () {
	assertInvalid('Hello %s', 'Ahoj', 'placeholders must be "%s", not ""');
	assertInvalid('%s has %d items', '%d položek má %s', 'placeholders must be "%s %d", not "%d %s"');
	assertInvalid('Hello {name}', 'Ahoj {jméno}', 'placeholders%a%');
	assertInvalid('Hello {{ name }}', 'Ahoj {{ jmeno }}', 'placeholders%a%');
	assertInvalid('Hello %name%', 'Ahoj %jmeno%', 'placeholders%a%');
	assertInvalid('Hello %(name)s', 'Ahoj %(jmeno)s', 'placeholders%a%');
	assertInvalid('Hello', 'Ahoj %s', 'placeholders%a%');
});


test('numbered and named placeholders can change their order', function () {
	foreach (['%1$s of %2$s' => '%2$s, %1$s', '{a} of {b}' => '{b}, {a}', '%a% of %b%' => '%b%, %a%'] as $text => $answer) {
		Assert::same($answer, translate($text, [$answer]));
	}
});


test('percent sign in a text is not a placeholder', function () {
	Assert::same('100 % jistota, sleva 5 %', translate('100% sure, 5% discount', ['100 % jistota, sleva 5 %']));
});


test('changed HTML tags are refused', function () {
	assertInvalid('<b>Bold</b>', '**Tučné**', 'HTML tags must be "</b> <b>", not ""');
	assertInvalid('<a href="/en">Home</a>', '<a href="/cs">Domů</a>', 'HTML tags%a%');
	Assert::same('<a title="Domů" href="/">D</a>', translate('<a title="Home" href="/">H</a>', ['<a title="Domů" href="/">D</a>']));
});


test('changed ignored parts are refused', function () {
	assertInvalid('Open ACME', 'Otevřít Vrchol', '"ACME" is missing', regex: 'ACME');
});


test('empty answer is refused and not sent back', function () {
	Assert::same('Ahoj', translate('Hello', ['', 'Ahoj'], $requests));
	Assert::count(2, body($requests[1])['messages']);
	assertInvalid('Hello', ' ', 'the translation is empty');
});


test('whitespace is kept and added text is removed', function () {
	Assert::same("\n Ahoj\n", translate("\n Hello\n", ['Ahoj ']));
	Assert::same('Ahoj', translate('Hello', ["<think>\nHello is...\n</think>\n\nAhoj"]));
	Assert::same('Ahoj', translate('Hello', ['"Ahoj"']));
	Assert::same('"Ahoj"', translate('"Hello"', ['"Ahoj"']));
	Assert::same('"A" a "B"', translate('Both "A" and "B"', ['"A" a "B"']));
	Assert::same(" \n", translate(" \n", []));
});


test('rate limit and overloaded service are retried later', function () {
	foreach ([429, 503, 529] as $status) {
		Assert::exception(
			fn() => translate('Hello', [new Response($status, [], '{"error":{"message":"Slow down"}}')]),
			RateLimitException::class,
			"LLM: Slow down ($status)",
		);
	}
});


test('other errors stop the translation', function () {
	$responses = [
		'LLM: No credit (429)' => new Response(429, [], '{"error":{"message":"No credit","code":"insufficient_quota"}}'),
		'LLM: model not found (404)' => new Response(404, [], '{"error":"model not found"}'),
		'LLM: Bad key (400)' => new Response(400, [], '[{"error":{"message":"Bad key"}}]'),
		'LLM: request failed (502)' => new Response(502, [], '<html>'),
		'LLM: unexpected response, check the URL of the API' => new Response(200, [], '<html>'),
	];
	foreach ($responses as $message => $response) {
		$e = Assert::exception(fn() => translate('Hello', [$response]), \RuntimeException::class, $message);
		Assert::same(\RuntimeException::class, $e::class);
	}
});


test('incomplete answer is refused', function () {
	$response = new Response(200, [], '{"choices":[{"message":{"content":"Aho"},"finish_reason":"length"}]}');
	Assert::exception(fn() => translate('Hello', [$response]), InvalidTranslationException::class);
});


test('cache key depends on everything sent to the model', function () {
	$sentence = Translation::create(null, 'Hello');
	$key = fn(Translation $sentence, string $model = 'a', ...$options) => (new LLMTranslator(new Client(), 'http://localhost', $model, ...$options))->getCacheKey($sentence);
	$commented = Translation::create(null, 'Hello');
	$commented->getExtractedComments()->add('Title');

	Assert::same($key($sentence), $key($sentence, apiKey: 'secret'));
	Assert::notSame($key($sentence), $key($commented));
	Assert::notSame($key($sentence), $key($sentence, 'b'));
	Assert::notSame($key($sentence), $key($sentence, instructions: 'Be formal'));
	Assert::notSame($key($sentence), $key($sentence, regex: 'x'));
});


test('plural forms are translated with examples of numbers', function () {
	$sentence = Translation::create(null, 'One file')->setPlural('%d files');
	$stack = HandlerStack::create(new MockHandler(array_map(
		fn(string $text) => new Response(200, [], json_encode(['choices' => [['message' => ['content' => $text]]]])),
		['Jeden soubor', '%d soubory', '5 souborů', '%d souborů'],
	)));
	$requests = [];
	$stack->push(Middleware::history($requests));
	$translator = (new LLMTranslator(new Client(['handler' => $stack]), 'http://localhost', 'a'))->from('en')->to('cs');

	Assert::same(['Jeden soubor', '%d soubory', '%d souborů'], $translator->getPluralTranslations($sentence, \potrans\PluralForms::fromLanguage('cs')));
	Assert::same(['One file', '%d files', '%d files'], array_map(fn(int $i) => body($requests[$i])['messages'][1]['content'], [0, 1, 2]));
	Assert::contains('numbers such as: 1.', body($requests[0])['messages'][0]['content']);
	Assert::contains('numbers such as: 2, 3, 4.', body($requests[1])['messages'][0]['content']);
	Assert::contains('numbers such as: 5, 6, 7, 8, 9.', body($requests[2])['messages'][0]['content']);
});

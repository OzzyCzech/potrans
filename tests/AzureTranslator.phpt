<?php declare(strict_types=1);

use Gettext\Translation;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use potrans\translator\AzureTranslator;
use potrans\translator\RateLimitException;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';


/**
 * Translate text with a mocked response, a callback creates the translation from the sent text
 *
 * @return array{string, \Psr\Http\Message\RequestInterface, string} translation, request, sent text
 */
function translate(string $text, ?callable $api = null, ?string $regex = null, string $from = 'en', string $to = 'cs', ?string $region = null): array {
	$history = [];
	$stack = HandlerStack::create(new MockHandler([
		function ($request) use ($api) {
			$sent = json_decode((string) $request->getBody(), true)[0]['Text'];
			$translation = $api ? $api($sent) : $sent;
			return new Response(200, [], json_encode([['translations' => [['text' => $translation, 'to' => 'cs']]]]));
		},
	]));
	$stack->push(Middleware::history($history));

	$translation = (new AzureTranslator(new Client(['handler' => $stack]), 'secret', $region, null, $regex))
		->from($from)->to($to)
		->getTranslation(Translation::create(null, $text));
	$request = $history[0]['request'];

	return [$translation, $request, json_decode((string) $request->getBody(), true)[0]['Text']];
}

function query(\Psr\Http\Message\RequestInterface $request): array {
	parse_str($request->getUri()->getQuery(), $query);
	return $query;
}

function failWith(Response $response): AzureTranslator {
	$client = new Client(['handler' => HandlerStack::create(new MockHandler([$response]))]);
	return (new AzureTranslator($client, 'secret'))->from('en')->to('cs');
}


test('plain text is sent without changes', function () {
	[$translation, $request, $sent] = translate("Tom & \"Jerry\" < 3\n%s", fn() => "Tom & \"Jerry\" < 3\n%s!");

	Assert::same("Tom & \"Jerry\" < 3\n%s!", $translation);
	Assert::same("Tom & \"Jerry\" < 3\n%s", $sent);
	Assert::same('api.cognitive.microsofttranslator.com', $request->getUri()->getHost());
	Assert::same(['api-version' => '3.0', 'from' => 'en', 'to' => 'cs', 'textType' => 'plain'], query($request));
	Assert::same('secret', $request->getHeaderLine('Ocp-Apim-Subscription-Key'));
	Assert::false($request->hasHeader('Ocp-Apim-Subscription-Region'));
});


test('region is sent when it is set', function () {
	Assert::same('westeurope', translate('Hello', region: 'westeurope')[1]->getHeaderLine('Ocp-Apim-Subscription-Region'));
});


test('languages are converted to Azure codes', function () {
	$codes = ['pt-BR' => 'pt', 'pt' => 'pt-PT', 'no' => 'nb', 'sr' => 'sr-Cyrl', 'zh' => 'zh-Hans', 'zh-Hant' => 'zh-Hant', 'de' => 'de'];
	foreach ($codes as $language => $code) {
		Assert::same($code, query(translate('Hello', to: $language)[1])['to']);
		Assert::same($code, query(translate('Hello', from: $language)[1])['from']);
	}
});


test('tags and entities are sent as HTML', function () {
	[$translation, $request, $sent] = translate(
		'<a href="?a=1&b=2">Tom</a> & "Jerry"&nbsp;< 3',
		fn(string $html) => str_replace('"Jerry"', '&quot;Jerry&quot;', $html)
	);

	Assert::same('html', query($request)['textType']);
	Assert::same('<a href="?a=1&b=2">Tom</a> &amp; "Jerry"&nbsp;&lt; 3', $sent);
	Assert::same('<a href="?a=1&b=2">Tom</a> & "Jerry"&nbsp;< 3', $translation);
});


test('entities from the original are kept', function () {
	Assert::same('Tom &amp; Jerry &lt;', translate('Tom &amp; Jerry &lt;')[0]);
});


test('ignored parts are protected and restored', function () {
	[$translation, $request, $sent] = translate(
		'Tom & {a&b} é {c}',
		fn() => '<span class="notranslate" data-potrans="1">{c}</span> &#233; Tom &amp; <span data-potrans="0" class="notranslate">{ changed }</span>',
		'\{[^}]+\}'
	);

	Assert::same('html', query($request)['textType']);
	Assert::same('Tom &amp; <span class="notranslate" data-potrans="0">{a&amp;b}</span> é <span class="notranslate" data-potrans="1">{c}</span>', $sent);
	Assert::same('{c} é Tom & {a&b}', $translation);
});


test('text without ignored parts is sent as plain', function () {
	Assert::same('plain', query(translate('Hello', regex: '\{[^}]+\}')[1])['textType']);
});


test('ignored parts do not break tags', function () {
	$text = '<a href="%s">Open %s</a>';
	[$translation, , $sent] = translate($text, null, '%s');
	Assert::same('<a href="%s">Open <span class="notranslate" data-potrans="0">%s</span></a>', $sent);
	Assert::same($text, $translation);

	// complete element is one part
	$text = 'Run <code>ls<br></code> <b>now</b>';
	[$translation, , $sent] = translate($text, null, '<code>.*?</code>');
	Assert::same('Run <span class="notranslate" data-potrans="0">&lt;code&gt;ls&lt;br&gt;&lt;/code&gt;</span> <b>now</b>', $sent);
	Assert::same($text, $translation);

	// incomplete elements keep their tags
	$text = 'A <b>B</b> C';
	[$translation, , $sent] = translate($text, null, 'A <b>B');
	Assert::same('<span class="notranslate" data-potrans="0">A </span><b><span class="notranslate" data-potrans="1">B</span></b> C', $sent);
	Assert::same($text, $translation);
	Assert::same($text, translate($text, null, '</?b>')[2]);
	Assert::same($text, translate($text, null, 'b>')[2]);
});


test('whitespace changed by the API is restored', function () {
	$api = fn(string $text) => str_replace("\n", " \n", trim($text));

	Assert::same("\n  A\n  B\n", translate("\n  A\n  B\n", $api)[0]);
	Assert::same(" <b>A</b>\nB ", translate(" <b>A</b>\nB ", $api)[0]);
	Assert::same(' %s A ', translate(' %s A ', $api, '%s')[0]);
	Assert::same("A \nB", translate("A \nB", fn() => "A \nB")[0]); // space from the original
});


test('empty text is not sent', function () {
	$client = new Client(['handler' => HandlerStack::create(new MockHandler([]))]);
	foreach (['', " \n"] as $text) {
		Assert::same($text, (new AzureTranslator($client, 'secret'))->from('en')->to('cs')->getTranslation(Translation::create(null, $text)));
	}
});


test('rate limit error is converted', function () {
	Assert::exception(
		fn() => failWith(new Response(429, [], '{"error":{"code":429001,"message":"Too many requests"}}'))->getTranslation(Translation::create(null, 'Hello')),
		RateLimitException::class,
		'Azure Translator: Too many requests (429001)',
	);
});


test('other errors are reported and not repeated', function () {
	$responses = [
		'Azure Translator: Free quota exceeded (403001)' => new Response(403, [], '{"error":{"code":403001,"message":"Free quota exceeded"}}'),
		'Azure Translator: request failed (502)' => new Response(502, [], '<html>Bad gateway</html>'),
		'Azure Translator: unexpected response' => new Response(200, [], '[]'),
	];
	foreach ($responses as $message => $response) {
		$e = Assert::exception(fn() => failWith($response)->getTranslation(Translation::create(null, 'Hello')), \RuntimeException::class, $message);
		Assert::notSame(RateLimitException::class, $e::class);
	}
});


test('text from the POT file is translated and changes the cache key', function () {
	$sentence = Translation::create(null, 'greeting');
	$pot = \Gettext\Translations::create();
	$pot->add(Translation::create(null, 'greeting')->translate('Hello'));

	$client = new Client(['handler' => HandlerStack::create(new MockHandler([
		function ($request) {
			Assert::same('[{"Text":"Hello"}]', (string) $request->getBody());
			return new Response(200, [], '[{"translations":[{"text":"Ahoj"}]}]');
		},
	]))]);
	$translator = new AzureTranslator($client, 'secret', null, $pot);

	Assert::same('Ahoj', $translator->from('en')->to('cs')->getTranslation($sentence));
	Assert::notSame((new AzureTranslator($client, 'secret'))->getCacheKey($sentence), $translator->getCacheKey($sentence));
});

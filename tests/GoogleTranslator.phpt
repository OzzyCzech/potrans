<?php declare(strict_types=1);

use Gettext\Translation;
use Google\ApiCore\ApiException;
use Google\ApiCore\InsecureCredentialsWrapper;
use Google\ApiCore\Testing\MockTransport;
use Google\Cloud\Translate\V3\Client\TranslationServiceClient;
use Google\Cloud\Translate\V3\TranslateTextRequest;
use Google\Cloud\Translate\V3\TranslateTextResponse;
use Google\Rpc\Code;
use potrans\translator\GoogleTranslator;
use potrans\translator\RateLimitException;
use potrans\translator\Translator;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';


/**
 * Translate text with a preset API response, return sent request and the result
 *
 * @return array{TranslateTextRequest, string}
 */
function translate(string $original, string $response): array {
	$transport = new MockTransport();
	$transport->addResponse(new TranslateTextResponse([
		'translations' => [new \Google\Cloud\Translate\V3\Translation(['translated_text' => $response])],
	]));
	$result = createTranslator($transport)->getTranslation(Translation::create(null, $original));

	return [$transport->popReceivedCalls()[0]->getRequestObject(), $result];
}

function createTranslator(MockTransport $transport): Translator {
	$client = new TranslationServiceClient([
		'transport' => $transport,
		'credentials' => new InsecureCredentialsWrapper(),
	]);

	return (new GoogleTranslator($client, 'project', 'global'))->from('en')->to('cs');
}


test('text without tags is sent and returned as plain text', function () {
	[$request, $result] = translate("Don't do A & B, 1 < 2", "Nedělej A & B, 1 < 2 &#39;");

	Assert::same('text/plain', $request->getMimeType());
	Assert::same("Don't do A & B, 1 < 2", $request->getContents()[0]);
	Assert::same('en', $request->getSourceLanguageCode());
	Assert::same('cs', $request->getTargetLanguageCode());
	Assert::same('Nedělej A & B, 1 < 2 &#39;', $result);
});


test('text with tags is sent as HTML and added entities are decoded', function () {
	[$request, $result] = translate('<b>Don\'t</b> do "A" & B', '<b>Ne</b> &quot;A&quot; &amp; B&#39;s');

	Assert::same('text/html', $request->getMimeType());
	Assert::same('<b>Ne</b> "A" & B\'s', $result);
});


test('entities used in the original HTML are kept', function () {
	[, $result] = translate('<b>A</b> &amp; B &lt;', '<b>A</b> &amp; B &lt;');

	Assert::same('<b>A</b> &amp; B &lt;', $result);
});


test('text with entities is sent as HTML', function () {
	[$request, $result] = translate('Terms&nbsp;&amp;&nbsp;Conditions', 'Podmínky&nbsp;&amp;&nbsp;ujednání');

	Assert::same('text/html', $request->getMimeType());
	Assert::same('Podmínky&nbsp;&amp;&nbsp;ujednání', $result);
});


test('only rate limit error is converted', function () {
	$fail = function (int $code): void {
		$transport = new MockTransport();
		$transport->addResponse(null, (object) ['code' => $code, 'details' => 'error']);
		createTranslator($transport)->getTranslation(Translation::create(null, 'Hello'));
	};

	Assert::exception(fn() => $fail(Code::RESOURCE_EXHAUSTED), RateLimitException::class);
	Assert::exception(fn() => $fail(Code::PERMISSION_DENIED), ApiException::class);
});

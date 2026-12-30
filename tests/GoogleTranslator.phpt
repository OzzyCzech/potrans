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
function translate(string $original, string $response, string $to = 'cs'): array {
	$transport = new MockTransport();
	$transport->addResponse(new TranslateTextResponse([
		'translations' => [new \Google\Cloud\Translate\V3\Translation(['translated_text' => $response])],
	]));
	$result = createTranslator($transport)->to($to)->getTranslation(Translation::create(null, $original));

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


test('line breaks and indentation of HTML are kept', function () {
	[$request, $result] = translate(
		"<a href=\"{url}\">Hi</a> {name},\n\t<b>A</b> & \"%s\" ",
		"<pre><a href=\"{url}\">Ahoj</a> <span class=\"notranslate\" data-potrans=\"0\">{name}</span> ,\n\t<b>A</b> &amp; \" <span class=\"notranslate\" data-potrans=\"1\">%s</span> \"</pre>",
	);

	Assert::same('text/html', $request->getMimeType());
	Assert::same(
		"<pre><a href=\"{url}\">Hi</a> <span class=\"notranslate\" data-potrans=\"0\">{name}</span>,\n\t<b>A</b> & \"<span class=\"notranslate\" data-potrans=\"1\">%s</span>\" </pre>",
		$request->getContents()[0],
	);
	Assert::same("<a href=\"{url}\">Ahoj</a> {name},\n\t<b>A</b> & \"%s\" ", $result);
});


test('spaces added after tags are removed', function () {
	[, $result] = translate("See <a>link</a>.\nBye", "<pre>Viz <a>odkaz</a> .\nAhoj</pre>");

	Assert::same("Viz <a>odkaz</a>.\nAhoj", $result);
});


test('line breaks and indentation of plain text are kept', function () {
	[$request, $result] = translate("1 < 2 & 3\n  - &item\n", "<pre>1 &lt; 2 &amp; 3\n  - &amp;položka&#39;</pre>");

	Assert::same('text/html', $request->getMimeType());
	Assert::same("<pre>1 &lt; 2 &amp; 3\n  - &amp;item\n</pre>", $request->getContents()[0]);
	Assert::same("1 < 2 & 3\n  - &položka'\n", $result);
});


test('common placeholders are protected in text with more lines', function () {
	foreach (['{name}', '{user.name}', '{{ name }}', '%count%', '%(name)s', '%s', '%1$s', '%.2f', '%dpx'] as $placeholder) {
		[$request] = translate("A $placeholder\nB", '<pre>A</pre>');
		$protected = $placeholder === '%dpx' ? '%d' : $placeholder;

		Assert::contains('<span class="notranslate" data-potrans="0">' . $protected . '</span>', $request->getContents()[0]);
	}
});


test('only spaces added next to placeholders are removed', function () {
	$name = '<span class="notranslate" data-potrans="0">{name}</span>';

	Assert::same("Soubor {name} (x)\nb", translate("{name}'s file (x)\nb", "<pre>Soubor $name (x)\nb</pre>")[1]);
	Assert::same("x, {name}\nb", translate("({name}) x\nb", "<pre>x, $name\nb</pre>")[1]);
	Assert::same("„{name}“\nb", translate("\"{name}\"\nb", "<pre>„ $name “\nb</pre>")[1]);
	Assert::same("\"{name}\"\nb", translate("\"{name}\"\nb", "<pre>&quot; $name &quot;\nb</pre>")[1]);
	Assert::same("{name}: a\nb", translate("{name}: a\nb", "<pre>$name : a\nb</pre>")[1]);
});


test('French spaces before punctuation are kept', function () {
	$name = '<span class="notranslate" data-potrans="0">{name}</span>';

	Assert::same("{name}\u{a0}: a\nb", translate("{name}: a\nb", "<pre>$name\u{a0}: a\nb</pre>", 'fr')[1]);
	Assert::same("{name} : <b>a</b> !\nb", translate("{name}: <b>a</b>!\nb", "<pre>$name : <b>a</b> !\nb</pre>", 'fr')[1]);
	Assert::same("{name}, <b>a</b>.\nb", translate("{name}, <b>a</b>.\nb", "<pre>$name , <b>a</b> .\nb</pre>", 'fr')[1]);
});


test('whitespace around the text is kept', function () {
	[$request, $result] = translate(" Hello\n", 'Ahoj');

	Assert::same('text/plain', $request->getMimeType());
	Assert::same(" Ahoj\n", $result);
	Assert::same("\n", translate("\n", "\n")[1]);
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

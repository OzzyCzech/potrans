<?php declare(strict_types=1);

use Gettext\Translation;
use potrans\translator\DeepLTranslator;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';


/**
 * Fake DeepL\DeepLClient that captures input and returns a preset response
 */
class FakeDeepLTranslator extends \DeepL\DeepLClient {
	public ?string $capturedText = null;
	public ?array $capturedOptions = null;
	private string $responseText;

	public function __construct(string $responseText) {
		// Skip parent constructor (needs API key)
		$this->responseText = $responseText;
	}

	public function translateText($texts, ?string $sourceLang, string $targetLang, ?array $options = null): \DeepL\TextResult {
		$this->capturedText = is_array($texts) ? $texts[0] : $texts;
		$this->capturedOptions = $options;

		return new \DeepL\TextResult($this->responseText, $targetLang, 0);
	}
}


test('getTranslation wraps ignored patterns in keep tags', function () {
	$fake = new FakeDeepLTranslator('přeloženo');
	$translator = new DeepLTranslator($fake, null, '\{[^}]+\}');
	$translator->from('en')->to('cs');

	$sentence = Translation::create(null, 'Hello {name}');
	$result = $translator->getTranslation($sentence);

	Assert::same('přeloženo', $result);
	Assert::contains('<keep>', $fake->capturedText);
	Assert::same('xml', $fake->capturedOptions['tag_handling']);
	Assert::same('keep', $fake->capturedOptions['ignore_tags']);
});


test('getTranslation strips keep tags from response', function () {
	$fake = new FakeDeepLTranslator('Ahoj <keep>{name}</keep>, vítejte');
	$translator = new DeepLTranslator($fake, null, '\{[^}]+\}');
	$translator->from('en')->to('cs');

	$sentence = Translation::create(null, 'Hello {name}, welcome');
	$result = $translator->getTranslation($sentence);

	Assert::same('Ahoj {name}, vítejte', $result);
});


test('getTranslation without regex sends text directly', function () {
	$fake = new FakeDeepLTranslator('Ahoj');
	$translator = new DeepLTranslator($fake);
	$translator->from('en')->to('cs');

	$sentence = Translation::create(null, 'Hello');
	$result = $translator->getTranslation($sentence);

	Assert::same('Ahoj', $result);
	Assert::notContains('<keep>', $fake->capturedText);
});


test('getTranslation decodes HTML entities in response', function () {
	$fake = new FakeDeepLTranslator('N&aacute;zev &amp; popis');
	$translator = new DeepLTranslator($fake);
	$translator->from('en')->to('cs');

	$sentence = Translation::create(null, 'Title & description');
	$result = $translator->getTranslation($sentence);

	Assert::same('Název & popis', $result);
});


test('getTranslation returns empty string for empty original without calling DeepL', function () {
	$fake = new FakeDeepLTranslator('should not be used');
	$translator = new DeepLTranslator($fake);
	$translator->from('en')->to('cs');

	$sentence = Translation::create(null, '');
	$result = $translator->getTranslation($sentence);

	Assert::same('', $result);
	Assert::null($fake->capturedText);
});


test('getCacheKey depends on the ignore pattern and the POT file', function () {
	$sentence = Translation::create(null, 'greeting');
	$pot = fn(string $text) => \Gettext\Translations::create()
		->add(Translation::create(null, 'greeting')->translate($text));
	$key = fn(...$args) => (new DeepLTranslator(new FakeDeepLTranslator(''), ...$args))->getCacheKey($sentence);

	Assert::same($key(), $key());
	Assert::notSame($key(), $key(null, '\{[^}]+\}'));
	Assert::notSame($key($pot('Hello')), $key($pot('Hi')));
});


test('getTranslation escapes only XML special characters', function () {
	$fake = new FakeDeepLTranslator('');
	(new DeepLTranslator($fake))->from('en')->to('cs')
		->getTranslation(Translation::create(null, 'Café © "A" & <b>B</b> &nbsp;'));

	Assert::same('Café © "A" &amp; &lt;b&gt;B&lt;/b&gt; &amp;nbsp;', $fake->capturedText);
});


test('getTranslation decodes quotes and keeps entities from the original', function () {
	$fake = new FakeDeepLTranslator('&quot;A&quot; &#39;B&#39; &apos;C&apos; &amp;nbsp; &lt;b&gt;');
	$result = (new DeepLTranslator($fake))->from('en')->to('cs')->getTranslation(Translation::create(null, 'text'));

	Assert::same('"A" \'B\' \'C\' &nbsp; <b>', $result);
});


test('ignore pattern is applied to the original text', function () {
	$sent = function (string $regex, string $text): string {
		$fake = new FakeDeepLTranslator('');
		(new DeepLTranslator($fake, null, $regex))->from('en')->to('cs')->getTranslation(Translation::create(null, $text));
		return $fake->capturedText;
	};

	Assert::same('A <keep>&lt;b&gt;</keep>B<keep>&lt;/b&gt;</keep> &amp; C', $sent('</?b>', 'A <b>B</b> & C'));
	Assert::same('See <keep>/a/b</keep>', $sent('/a/b', 'See /a/b'));
	Assert::same('See <keep>/a/b</keep>', $sent('\/a\/b', 'See /a/b')); // escaped slash still works
	Assert::same('<keep>%s</keep> <keep>{x}</keep> é', $sent('(%s)|(\{x\})', '%s {x} é'));
	Assert::same('ab', $sent('x*', 'ab')); // empty matches
});


test('invalid ignore pattern is reported', function () {
	Assert::exception(
		fn() => new DeepLTranslator(new FakeDeepLTranslator(''), null, '(abc'),
		\InvalidArgumentException::class,
		'Invalid regular expression "(abc"%a%',
	);
});


test('rate limit error is converted', function () {
	$client = new class('') extends FakeDeepLTranslator {
		public function translateText($texts, ?string $sourceLang, string $targetLang, ?array $options = null): \DeepL\TextResult {
			throw new \DeepL\TooManyRequestsException('Too many requests');
		}
	};

	$e = Assert::exception(
		fn() => (new DeepLTranslator($client))->from('en')->to('cs')->getTranslation(Translation::create(null, 'Hello')),
		\potrans\translator\RateLimitException::class,
		'Too many requests',
	);
	Assert::type(\DeepL\TooManyRequestsException::class, $e->getPrevious());
});


test('plural forms use both texts from the POT file', function () {
	$fake = new class('') extends FakeDeepLTranslator {
		public array $texts = [];
		public function translateText($texts, ?string $sourceLang, string $targetLang, ?array $options = null): \DeepL\TextResult {
			$this->texts[] = $texts;
			return new \DeepL\TextResult($texts, $targetLang, 0);
		}
	};
	$pot = \Gettext\Translations::create();
	$pot->add(Translation::create(null, 'files')->setPlural('files')->translate('%d file')->translatePlural('%d files'));
	$sentence = Translation::create(null, 'files')->setPlural('files');
	$translator = (new DeepLTranslator($fake, $pot))->from('en')->to('cs');

	Assert::same(['%d file', '%d files', '%d files'], $translator->getPluralTranslations($sentence, \potrans\PluralForms::fromLanguage('cs')));
	Assert::same(['1 file', '2 files', '5 files'], $fake->texts);
	Assert::notSame((new DeepLTranslator($fake))->getCacheKey($sentence), $translator->getCacheKey($sentence));
});

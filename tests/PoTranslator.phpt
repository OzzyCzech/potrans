<?php declare(strict_types=1);

use Gettext\Translation;
use Gettext\Translations;
use potrans\PoTranslator;
use potrans\translator\Translator;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';


class NullTranslator implements Translator {
	public function from(string $from): Translator { return $this; }
	public function to(string $to): Translator { return $this; }
	public function getTranslation(Translation $sentence): string { return ''; }
}

class RecordingTranslator implements Translator {
	public array $called = [];
	public int $callCount = 0;
	public string $prefix = 'translated: ';

	public function from(string $from): Translator { return $this; }
	public function to(string $to): Translator { return $this; }
	public function getTranslation(Translation $sentence): string {
		$this->called[] = $sentence->getOriginal();
		$this->callCount++;
		return $this->prefix . $sentence->getOriginal();
	}
}


test('loadFile loads PO file correctly', function () {
	$potrans = new PoTranslator(new NullTranslator(), new ArrayAdapter());
	$translations = $potrans->loadFile(__DIR__ . '/example-cs_CZ.po');

	Assert::type(Translations::class, $translations);
	Assert::count(8, $translations);
});


test('savePoFile writes valid PO file', function () {
	$potrans = new PoTranslator(new NullTranslator(), new ArrayAdapter());
	$potrans->loadFile(__DIR__ . '/example-cs_CZ.po');

	$output = TEMP_DIR . '/output.po';
	$result = $potrans->savePoFile($output);

	Assert::true($result);
	Assert::true(file_exists($output));
	Assert::contains('msgid "Username"', file_get_contents($output));

	@unlink($output);
});


test('saveMoFile writes valid MO file', function () {
	$potrans = new PoTranslator(new NullTranslator(), new ArrayAdapter());
	$potrans->loadFile(__DIR__ . '/example-cs_CZ.po');

	$output = TEMP_DIR . '/output.mo';
	$result = $potrans->saveMoFile($output);

	Assert::true($result);
	Assert::true(file_exists($output));
	Assert::true(filesize($output) > 0);
	Assert::contains('Plural-Forms: nplurals=2; plural=(n > 1);', file_get_contents($output));

	@unlink($output);
});


test('translate calls translator for untranslated sentences', function () {
	$recorder = new RecordingTranslator();

	$potrans = new PoTranslator($recorder, new ArrayAdapter());
	$potrans->loadFile(__DIR__ . '/example-cs_CZ.po');

	$results = [];
	foreach ($potrans->translate('en', 'cs') as $sentence) {
		$results[] = $sentence->getTranslation();
	}

	Assert::count(8, $results);
	Assert::count(8, $recorder->called);
	Assert::contains('translated: Username', $results);
	Assert::contains('translated: Password', $results);
});


test('translate skips already translated sentences when force is false', function () {
	$recorder = new RecordingTranslator();

	$translations = Translations::create('test');
	$t1 = Translation::create(null, 'Hello');
	$t2 = Translation::create(null, 'World');
	$t2->translate('Svět');
	$translations->add($t1);
	$translations->add($t2);

	$tmpFile = TEMP_DIR . '/partial.po';
	(new \Gettext\Generator\PoGenerator())->generateFile($translations, $tmpFile);

	$potrans = new PoTranslator($recorder, new ArrayAdapter());
	$potrans->loadFile($tmpFile);

	iterator_to_array($potrans->translate('en', 'cs', false));

	Assert::same(1, $recorder->callCount);

	@unlink($tmpFile);
});


test('translate re-translates everything when force is true', function () {
	$recorder = new RecordingTranslator();

	$translations = Translations::create('test');
	$t1 = Translation::create(null, 'Hello');
	$t2 = Translation::create(null, 'World');
	$t2->translate('Svět');
	$translations->add($t1);
	$translations->add($t2);

	$tmpFile = TEMP_DIR . '/force.po';
	(new \Gettext\Generator\PoGenerator())->generateFile($translations, $tmpFile);

	$potrans = new PoTranslator($recorder, new ArrayAdapter());
	$potrans->loadFile($tmpFile);

	iterator_to_array($potrans->translate('en', 'cs', true));

	Assert::same(2, $recorder->callCount);

	@unlink($tmpFile);
});


test('translate uses cache for repeated translations', function () {
	$recorder = new RecordingTranslator();
	$cache = new ArrayAdapter();

	$potrans = new PoTranslator($recorder, $cache);
	$potrans->loadFile(__DIR__ . '/example-cs_CZ.po');

	// First run - populates cache
	iterator_to_array($potrans->translate('en', 'cs'));
	$firstRunCount = $recorder->callCount;

	// Second run with same cache - should use cached values
	$potrans2 = new PoTranslator($recorder, $cache);
	$potrans2->loadFile(__DIR__ . '/example-cs_CZ.po');
	iterator_to_array($potrans2->translate('en', 'cs'));

	Assert::same($firstRunCount, $recorder->callCount);
});


/**
 * Reach the rate limit given number of times before translating
 */
class RateLimitedTranslator extends RecordingTranslator {
	public function __construct(private int $failures) {}

	public function getTranslation(Translation $sentence): string {
		if ($this->failures-- > 0) {
			throw new \potrans\translator\RateLimitException('Too many requests');
		}
		return parent::getTranslation($sentence);
	}
}

class NoSleepPoTranslator extends PoTranslator {
	public array $delays = [];

	protected function sleep(int $seconds): void {
		$this->delays[] = $seconds;
	}
}


test('translate retries the same sentence after a rate limit error', function () {
	$recorder = new RateLimitedTranslator(4);
	$potrans = new NoSleepPoTranslator($recorder, new ArrayAdapter());
	$potrans->loadFile(__DIR__ . '/example-cs_CZ.po');

	Assert::count(8, iterator_to_array($potrans->translate('en', 'cs'), false));
	Assert::same(8, $recorder->callCount);
	Assert::same([1, 2, 4, 8], $potrans->delays);
});


test('translate fails when the rate limit error persists', function () {
	$potrans = new NoSleepPoTranslator(new RateLimitedTranslator(5), new ArrayAdapter());
	$potrans->loadFile(__DIR__ . '/example-cs_CZ.po');

	Assert::exception(
		fn() => iterator_to_array($potrans->translate('en', 'cs'), false),
		\potrans\translator\RateLimitException::class,
	);
	Assert::same([1, 2, 4, 8], $potrans->delays);
});


/**
 * Save PO content to a temporary file and load it
 */
function loadContent(PoTranslator $potrans, string $content): Translations {
	$file = TEMP_DIR . '/' . uniqid('content', true) . '.po';
	file_put_contents($file, $content);
	try {
		return $potrans->loadFile($file);
	} finally {
		unlink($file);
	}
}


test('translate skips obsolete entries', function () {
	$recorder = new RecordingTranslator();
	$potrans = new PoTranslator($recorder, new ArrayAdapter());
	$translations = loadContent($potrans, <<<'PO'
		msgid "Hello"
		msgstr ""

		#~ msgid "Obsolete"
		#~ msgstr "Zastaralé"
		PO);

	iterator_to_array($potrans->translate('en', 'cs', true), false);

	Assert::same(['Hello'], $recorder->called);
	Assert::same('Zastaralé', $translations->find(null, 'Obsolete')->getTranslation());
});


/**
 * Translator with settings which are part of the cache key
 */
class ConfiguredTranslator extends RecordingTranslator implements \potrans\translator\CacheKeyProvider {
	public string $settings = 'a';

	public function getCacheKey(Translation $sentence): string {
		return $this->settings;
	}
}


test('cache distinguishes sentences by context', function () {
	$recorder = new RecordingTranslator();
	$potrans = new PoTranslator($recorder, new ArrayAdapter());
	loadContent($potrans, <<<'PO'
		msgctxt "verb"
		msgid "Open"
		msgstr ""

		msgctxt "adjective"
		msgid "Open"
		msgstr ""
		PO);

	iterator_to_array($potrans->translate('en', 'cs'), false);

	Assert::same(2, $recorder->callCount);
});


test('cache distinguishes translators and their settings', function () {
	$cache = new ArrayAdapter();
	$translate = function (Translator $translator) use ($cache): void {
		$potrans = new PoTranslator($translator, $cache);
		$potrans->loadFile(__DIR__ . '/example-cs_CZ.po');
		iterator_to_array($potrans->translate('en', 'cs'), false);
	};

	$translate($recorder = new RecordingTranslator());
	$translate($configured = new ConfiguredTranslator());
	Assert::same(8, $recorder->callCount);
	Assert::same(8, $configured->callCount);

	$translate($configured);
	Assert::same(8, $configured->callCount);

	$configured->settings = 'b';
	$translate($configured);
	Assert::same(16, $configured->callCount);
});


test('force ignores cached translations and saves new ones', function () {
	$recorder = new RecordingTranslator();
	$potrans = new PoTranslator($recorder, new ArrayAdapter());
	$translate = function (bool $force) use ($potrans): string {
		$potrans->loadFile(__DIR__ . '/example-cs_CZ.po');
		return iterator_to_array($potrans->translate('en', 'cs', $force), false)[0]->getTranslation();
	};

	$translate(false);
	$recorder->prefix = 'new: ';

	Assert::match('translated: %a%', $translate(false));
	Assert::match('new: %a%', $translate(true));
	Assert::match('new: %a%', $translate(false));
});


test('sentences without a valid translation are skipped and not cached', function () {
	$translator = new class extends RecordingTranslator {
		public bool $valid = false;

		public function getTranslation(Translation $sentence): string {
			if (!$this->valid && $sentence->getOriginal() === 'Username') {
				throw new \potrans\translator\InvalidTranslationException('wrong');
			}
			return parent::getTranslation($sentence);
		}
	};
	$potrans = new PoTranslator($translator, new ArrayAdapter());

	$translations = $potrans->loadFile(__DIR__ . '/example-cs_CZ.po');
	Assert::count(7, iterator_to_array($potrans->translate('en', 'cs'), false));
	Assert::false($translations->find(null, 'Username')->isTranslated());
	Assert::count(1, $potrans->getSkipped());
	Assert::same('Username', $potrans->getSkipped()[0][0]->getOriginal());
	Assert::same('wrong', $potrans->getSkipped()[0][1]);

	$translator->valid = true;
	Assert::count(1, iterator_to_array($potrans->translate('en', 'cs'), false));
	Assert::same([], $potrans->getSkipped());
});

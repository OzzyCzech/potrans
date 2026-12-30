<?php declare(strict_types=1);

use Gettext\Translation;
use potrans\PluralForms;
use potrans\PoTranslator;
use potrans\translator\TranslatorAbstract;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';


/**
 * Translate with a map of texts, others are returned in brackets
 */
class PluralFakeTranslator extends TranslatorAbstract {
	public array $texts = [];

	public function __construct(private array $translations = []) {}

	public function getTranslation(Translation $sentence): string {
		$this->texts[] = $sentence->getOriginal();
		return $this->translations[$sentence->getOriginal()] ?? '[' . $sentence->getOriginal() . ']';
	}
}

function translatePlurals(string $singular, string $plural, string $language, array $translations = [], ?array &$texts = null): array {
	$translator = new PluralFakeTranslator($translations);
	$result = $translator->getPluralTranslations(
		Translation::create(null, $singular)->setPlural($plural),
		PluralForms::fromLanguage($language)
	);
	$texts = $translator->texts;
	return $result;
}

/**
 * Translate content of PO file and return the new content
 */
function translatePo(string $content, \potrans\translator\Translator $translator, bool $force = false, ?ArrayAdapter $cache = null, ?int &$count = 0): string {
	$file = TEMP_DIR . '/' . uniqid('plural', true) . '.po';
	file_put_contents($file, $content);
	try {
		$potrans = new PoTranslator($translator, $cache ?? new ArrayAdapter());
		$potrans->loadFile($file);
		$count = count(iterator_to_array($potrans->translate('en', 'cs', $force), false));
		$potrans->savePoFile($file);
		return file_get_contents($file);
	} finally {
		unlink($file);
	}
}


test('header is parsed like in C', function () {
	$forms = fn(string $rule, int $count = 3) => PluralForms::fromHeader("nplurals=$count; plural=$rule;")?->getExamples();

	// nested ternary without parentheses
	$cs = $forms('(n==1) ? 0 : (n>=2 && n<=4) ? 1 : 2');
	Assert::same([1], $cs[0]);
	Assert::same([2, 3, 4], $cs[1]);
	Assert::same([0, 5, 6], array_slice($cs[2], 0, 3));
	Assert::equal($cs, PluralForms::fromLanguage('cs')->getExamples());

	$ru = $forms('(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2)');
	Assert::equal(PluralForms::fromLanguage('ru')->getExamples(), $ru);

	Assert::same([0, 1], $forms('n>1', 2)[0]);
	Assert::same([1], $forms('!(n==1)', 2)[0]);
	Assert::count(1, $forms('0', 1));
	Assert::same('nplurals=2; plural=n != 1;', PluralForms::fromHeader("nplurals = 2 ; plural = n != 1")->getHeader());
});


test('invalid headers are refused', function () {
	$headers = [
		null, '', 'nplurals=INTEGER; plural=EXPRESSION;', 'nplurals=0; plural=0;', 'nplurals=1; plural=n;', 'nplurals=2; plural=n!=;',
		'nplurals=2; plural=(n!=1;', 'nplurals=2; plural=n!=1);', 'nplurals=2; plural=1%0;', 'nplurals=2; plural=n>1 ? 1;', 'nplurals=2; plural=system(1);',
	];
	foreach ($headers as $header) {
		Assert::null(PluralForms::fromHeader($header), (string) $header);
	}
	Assert::null(PluralForms::fromLanguage('xx'));
});


test('rules of all languages can be used', function () {
	foreach (\Gettext\Languages\Language::getAll() as $language) {
		$forms = PluralForms::fromLanguage($language->id);
		Assert::same(count($language->categories), $forms->getCount(), $language->id);
		Assert::notNull(PluralForms::fromHeader($forms->getHeader()), $language->id);
	}
});


test('numbers are used instead of the placeholder', function () {
	$translations = ['1 file' => '1 soubor', '2 files' => '2 soubory', '5 files' => '5 souborů'];
	foreach (['%d', '%1$d', '%i', '%s', '{count}', '{{ count }}', '%count%', '%(num)d'] as $placeholder) {
		Assert::same(
			["$placeholder soubor", "$placeholder soubory", "$placeholder souborů"],
			translatePlurals("$placeholder file", "$placeholder files", 'cs', $translations),
			$placeholder
		);
	}
});


test('other placeholders and numbers are kept', function () {
	Assert::same('[%s has %d files]', translatePlurals('%s has %d file', '%s has %d files', 'cs', [], $texts)[1]);
	Assert::same('%s has 2 files', $texts[1]);

	Assert::same('[%d of 2 files]', translatePlurals('%d of 1 file', '%d of 2 files', 'cs', [], $texts)[1]);
	Assert::same('3 of 2 files', $texts[1]);

	Assert::same('[%1$s: %2$d]', translatePlurals('%1$s: %2$d', '%1$s: %2$d', 'cs', [])[1]);
});


test('text with the placeholder is used when the number is lost', function () {
	$translations = ['2 files' => 'dva soubory', '3 files' => 'tři soubory', '%d files' => '%d souborů'];
	Assert::same('%d souborů', translatePlurals('%d file', '%d files', 'cs', $translations, $texts)[1]);
	Assert::same(['1 file', '2 files', '3 files', '%d files', '5 files'], $texts);
});


test('singular text is used only for one', function () {
	translatePlurals('One file', '%d files', 'cs', [], $texts);
	Assert::same(['One file', '2 files', '5 files'], $texts);

	translatePlurals('One file', '%d files', 'ru', [], $texts); // the first form is used for 1, 21, 31...
	Assert::same(['21 files', '2 files', '5 files'], $texts);

	translatePlurals('Delete file', 'Delete files', 'ru', [], $texts);
	Assert::same(['Delete file', 'Delete files', 'Delete files'], $texts);

	translatePlurals('One file', '%d files', 'ja', [], $texts);
	Assert::same(['2 files'], $texts);
});


test('all forms are saved with a missing header', function () {
	$content = translatePo("msgid \"%d file\"\nmsgid_plural \"%d files\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n", new PluralFakeTranslator());

	Assert::contains('"Plural-Forms: nplurals=3; plural=(n == 1) ? 0 : ((n >= 2 && n <= 4) ? 1 : 2);\n"', $content);
	Assert::contains("msgstr[0] \"[%d file]\"\nmsgstr[1] \"[%d files]\"\nmsgstr[2] \"[%d files]\"\n", $content);

	Assert::notContains('Plural-Forms', translatePo("msgid \"File\"\nmsgstr \"\"\n", new PluralFakeTranslator()));
});


test('number of forms in the header is respected', function () {
	$content = translatePo("msgid \"\"\nmsgstr \"\"\n\"Plural-Forms: nplurals=2; plural=(n > 1);\\n\"\n\nmsgid \"%d file\"\nmsgid_plural \"%d files\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n", new PluralFakeTranslator());

	Assert::contains('msgstr[1]', $content);
	Assert::notContains('msgstr[2]', $content);
});


test('only missing forms are added without force', function () {
	$po = "msgid \"%d file\"\nmsgid_plural \"%d files\"\nmsgstr[0] \"%d soubor\"\nmsgstr[1] \"\"\nmsgstr[2] \"\"\n";
	Assert::contains("msgstr[0] \"%d soubor\"\nmsgstr[1] \"[%d files]\"\nmsgstr[2] \"[%d files]\"\n", translatePo($po, new PluralFakeTranslator()));
	Assert::contains('msgstr[0] "[%d file]"', translatePo($po, new PluralFakeTranslator(), true));

	$translated = "msgid \"%d file\"\nmsgid_plural \"%d files\"\nmsgstr[0] \"a\"\nmsgstr[1] \"b\"\nmsgstr[2] \"c\"\n";
	translatePo($translated, new PluralFakeTranslator(), count: $count);
	Assert::same(0, $count);
});


test('plural forms are cached separately from a sentence without them', function () {
	$cache = new ArrayAdapter();
	$translator = new PluralFakeTranslator();
	$plural = "msgid \"File\"\nmsgid_plural \"Files\"\nmsgstr[0] \"\"\n";

	Assert::contains('msgstr "[File]"', translatePo("msgid \"File\"\nmsgstr \"\"\n", $translator, false, $cache));
	Assert::contains('msgstr[2] "[Files]"', translatePo($plural, $translator, false, $cache));
	$count = count($translator->texts);
	Assert::contains('msgstr[2] "[Files]"', translatePo($plural, $translator, false, $cache));
	Assert::count($count, $translator->texts);
});


test('translators without plural forms translate the first form', function () {
	$translator = new class implements \potrans\translator\Translator {
		public function from(string $from): \potrans\translator\Translator { return $this; }
		public function to(string $to): \potrans\translator\Translator { return $this; }
		public function getTranslation(Translation $sentence): string { return 'x'; }
	};
	$content = translatePo("msgid \"File\"\nmsgid_plural \"Files\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n", $translator);

	Assert::contains("msgstr[0] \"x\"\nmsgstr[1] \"\"\n", $content);
});

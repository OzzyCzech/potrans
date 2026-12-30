---
title: Custom translator
nav_order: 4
---

# Custom translator

Use the `--translator` option to change how sentences are translated:

```shell
vendor/bin/potrans deepl cs.po --apikey=<your-api-key> --translator=path/to/CustomTranslator.php
```

The file returns an instance of `\potrans\translator\Translator`. It can use the `$input` and `$output` variables of the
command.

```php
<?php

use Gettext\Translation;
use potrans\translator\TranslatorAbstract;

class CustomTranslator extends TranslatorAbstract {

	public function getTranslation(Translation $sentence): string {
		// languages are in $this->from and $this->to
		return my_translate($sentence->getOriginal(), $this->from, $this->to);
	}
}

return new CustomTranslator();
```

See [DeepLTranslatorEscaped.php](https://github.com/OzzyCzech/potrans/blob/main/examples/DeepLTranslatorEscaped.php) for a
complete example.

## Exceptions

| Exception | Result |
|:----------|:-------|
| `\potrans\translator\RateLimitException` | The sentence is translated again after a delay |
| `\potrans\translator\InvalidTranslationException` | The sentence is left untranslated and listed in the output |
| Any other | The translation stops, finished sentences are saved |

## Plural forms

Classes extending `TranslatorAbstract` translate plural forms with `getTranslation()`. Other classes can implement
`\potrans\translator\PluralTranslator`, otherwise only the first form is translated.

## Cache

Implement `\potrans\translator\CacheKeyProvider` when the translation depends on anything besides the sentence and languages,
e.g. on settings of the translator.

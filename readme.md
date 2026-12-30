<div align="center">

![Packagist Version](https://img.shields.io/packagist/v/om/potrans?style=for-the-badge)
![Packagist License](https://img.shields.io/packagist/l/om/potrans?style=for-the-badge)
![Packagist Downloads](https://img.shields.io/packagist/dm/om/potrans?style=for-the-badge)

</div>

# PO file translator

Potrans is a PHP command line tool for automatic translation of [Gettext](https://www.gnu.org/software/gettext/) PO
files with [Google Translator](https://cloud.google.com/translate), [DeepL Translator](https://www.deepl.com/),
[Azure Translator](https://azure.microsoft.com/en-us/products/ai-foundry/tools/translator) or a large language model.

## Install

You can add `om/potrans` to your PHP project as follows:

```shell
composer require --dev om/potrans
```

or you can clone this repository and then run `./bin/potrans`

## Google Translator

```shell
bin/potrans google --help
```

```text
Description:
  Translate PO file with Google Translator API

Usage:
  google [options] [--] <input> [<output>]

Arguments:
  input                          Input PO file path
  output                         Output PO, MO files directory [default: input file directory]

Options:
      --from=FROM                Source language (default: en) [default: "en"]
      --to=TO                    Target language (default: Language header or input file name)
      --dir=DIR                  Root directory (default: current working directory)
      --force                    Force re-translate including translated sentences
      --only                     Create only PO file, no MO file
      --wait=WAIT                Wait between translations in milliseconds [default: false]
      --credentials=CREDENTIALS  Path to Google Credentials file [default: "./credentials.json"]
      --project=PROJECT          Google Cloud Project ID [default: project_id from credentials.json]
      --location=LOCATION        Google Cloud Location [default: "global"]
      --translator[=TRANSLATOR]  Path to custom translator instance
      --cache|--no-cache         Load from cache or not
  -h, --help                     Display help for the given command. When no command is given display help for the list command
  -q, --quiet                    Do not output any message
  -V, --version                  Display this application version
      --ansi|--no-ansi           Force (or disable --no-ansi) ANSI output
  -n, --no-interaction           Do not ask any interactive question
  -v|vv|vvv, --verbose           Increase the verbosity of messages: 1 for normal output, 2 for more verbose output and 3 for debug
```

### Example commands

Follow command will translate whole content of `tests/example-cs_CZ.po` from English (default) to Czech language, which is
detected from the `Language` header of the PO file or from its name (`cs.po`, `cs_CZ.po`, `example-cs_CZ.po`):

```bash
bin/potrans google tests/example-cs_CZ.po ~/Downloads \
  --credentials=your-credentials-file.json
```

You can also change source and target language with `--from` and `--to` parameters:

```bash
bin/potrans google tests/example-cs_CZ.po ~/Downloads \
  --credentials=your-credentials-file.json \
  --from=en \
  --to=de
```

### Google Translate API Pricing

Google Translate API pricing is based on usage. Translation usage is calculated in millions of characters (M), where 1
M = 10^6 characters. For more information, see the
[Pricing FAQ](https://cloud.google.com/translate/pricing).

* [Translaton API](https://cloud.google.com/translate)
* [Quick Starts](https://cloud.google.com/translate/docs/quickstarts)
* [Supported languages](https://developers.google.com/translate/v2/using_rest#language-params)

### Getting Google Translation Credentials

1. Open [Google Cloud Console](https://console.cloud.google.com/) website
2. Create a new **Project** (or select existing one)
3. Search for [translate API](https://cloud.google.com/translate/docs/apis) and enable it then
4. Go to [IAM & Admin](https://console.cloud.google.com/iam-admin/iam) > *Service Accounts* and click to **+ Create
   service account**
5. Chose *Service account name* and *Service account ID* and click to **Create and continue**
6. Grant this service account access to project and add follow roles **Cloud Translation API Editor**, **AutoML Editor**
7. Create new Keys and **download credentials JSON file**

You can watch it here:

[<img src="https://img.youtube.com/vi/SCyP1AN2-EE/maxresdefault.jpg" width="50%" style="margin:auto">](https://www.youtube.com/watch?v=SCyP1AN2-EE)

## DeepL Translator

```shell
bin/potrans deepl --help
```

```text
Description:
  Translate PO file with DeepL Translator API

Usage:
  deepl [options] [--] <input> [<output>]

Arguments:
  input                          Input PO file path
  output                         Output PO, MO files directory [default: input file directory]

Options:
      --from=FROM                Source language (default: en) [default: "en"]
      --to=TO                    Target language (default: Language header or input file name)
      --dir=DIR                  Root directory (default: current working directory)
      --force                    Force re-translate including translated sentences
      --only                     Create only PO file, no MO file
      --wait=WAIT                Wait between translations in milliseconds [default: false]
      --translator[=TRANSLATOR]  Path to custom translator instance
      --cache|--no-cache         Load from cache or not
      --ignore=IGNORE            Regular expression to ignore parts of the text
      --pot=POT                  POT file path for mapping translations
      --apikey=APIKEY            Deepl API Key
  -h, --help                     Display help for the given command. When no command is given display help for the list command
  -q, --quiet                    Do not output any message
  -V, --version                  Display this application version
      --ansi|--no-ansi           Force (or disable --no-ansi) ANSI output
  -n, --no-interaction           Do not ask any interactive question
  -v|vv|vvv, --verbose           Increase the verbosity of messages: 1 for normal output, 2 for more verbose output and 3 for debug

```

### Example commands

```shell
bin/potrans deepl tests/example-cs_CZ.po ~/Downloads --from=en --to=cs --apikey=<your-deepl-api-key> -vvv
```

### DeepL Translator API pricing

DeepL Translator [API pricing](https://www.deepl.com/pro-api) is based on a monthly subscription. There is a maximum of
500,000 characters/month for free.

For more information, visit [DeepL Pro API](https://www.deepl.com/pro-api).

### Getting Api Key

1. Register [free Account](https://www.deepl.com/pro)
2. Visit [Account summary](https://www.deepl.com/pro-account/summary)
3. Find the Authentication Key for the DeepL API.

### Environment variables

You can use environment variables to set the DeepL API key.

```dotenv:.env
DEEPL_API_KEY=<your-deepl-api-key>
```

The key is taken from the `--apikey` option, then from the environment, and then from the `.env` file in the root directory.

## Azure Translator

```shell
bin/potrans azure --help
```

```text
Description:
  Translate PO file with Azure Translator API

Usage:
  azure [options] [--] <input> [<output>]

Arguments:
  input                          Input PO file path
  output                         Output PO, MO files directory [default: input file directory]

Options:
      --from=FROM                Source language (default: en) [default: "en"]
      --to=TO                    Target language (default: Language header or input file name)
      --dir=DIR                  Root directory (default: current working directory)
      --force                    Force re-translate including translated sentences
      --only                     Create only PO file, no MO file
      --wait=WAIT                Wait between translations in milliseconds [default: false]
      --translator[=TRANSLATOR]  Path to custom translator instance
      --cache|--no-cache         Load from cache or not
      --ignore=IGNORE            Regular expression to ignore parts of the text
      --pot=POT                  POT file path for mapping translations
      --apikey=APIKEY            Azure Translator key
      --region=REGION            Azure resource region, e.g. westeurope (not needed for global resources)
```

### Example commands

```shell
bin/potrans azure tests/example-cs_CZ.po ~/Downloads --from=en --to=cs --apikey=<your-azure-key> --region=westeurope
```

Parts of the text such as placeholders can be kept untranslated with a regular expression:

```shell
bin/potrans azure tests/example-cs_CZ.po ~/Downloads --region=westeurope --ignore='%[sd]|\{[^}]+\}'
```

Language `pt` is European Portuguese, use `pt-BR` for Brazilian Portuguese.

### Azure Translator pricing

The free tier (F0) covers 2 million characters per month. For more information, see
[Azure Translator pricing](https://azure.microsoft.com/en-us/pricing/details/translator/).

* [Supported languages](https://learn.microsoft.com/en-us/azure/ai-services/translator/language-support)

### Getting the key

1. Create a **Translator** resource in the [Azure Portal](https://portal.azure.com/)
2. Open **Keys and Endpoint** of the resource
3. Copy one of the keys and **Location/Region**

### Environment variables

```dotenv:.env
AZURE_TRANSLATOR_KEY=<your-azure-key>
AZURE_TRANSLATOR_REGION=<your-azure-region>
```

Options `--apikey` and `--region` have priority over the environment, and the environment over the `.env` file in the
root directory.

## LLM Translator

Translates with a large language model through an OpenAI-compatible API (`/chat/completions`), which is supported by many
hosted services and by local servers such as [Ollama](https://ollama.com/).

```shell
bin/potrans llm --help
```

```text
Description:
  Translate PO file with a large language model (OpenAI-compatible API)

Usage:
  llm [options] [--] <input> [<output>]

Arguments:
  input                          Input PO file path
  output                         Output PO, MO files directory [default: input file directory]

Options:
      --from=FROM                Source language (default: en) [default: "en"]
      --to=TO                    Target language (default: Language header or input file name)
      --dir=DIR                  Root directory (default: current working directory)
      --force                    Force re-translate including translated sentences
      --only                     Create only PO file, no MO file
      --wait=WAIT                Wait between translations in milliseconds [default: false]
      --translator[=TRANSLATOR]  Path to custom translator instance
      --cache|--no-cache         Load from cache or not
      --ignore=IGNORE            Regular expression to ignore parts of the text
      --pot=POT                  POT file path for mapping translations
      --url=URL                  Base URL of OpenAI-compatible API, e.g. http://localhost:11434/v1
      --model=MODEL              Name of the model
      --apikey=APIKEY            API key (not needed for local models)
      --prompt=PROMPT            Path to a file with extra instructions, e.g. tone or glossary
```

### Example commands

```shell
bin/potrans llm tests/example-cs_CZ.po ~/Downloads --url=http://localhost:11434/v1 --model=<model>
```

The model also gets the context (`msgctxt`) and extracted comments (`#.`) of each sentence. Tone and terminology can be
described in a text file:

```shell
bin/potrans llm tests/example-cs_CZ.po ~/Downloads --url=<url> --model=<model> --prompt=prompt.txt
```

```text
Use a formal tone. Do not translate the product name "Example".
Translate "dashboard" as "přehled".
```

### Checks of the translation

Placeholders (`%s`, `%1$s`, `%count%`, `{name}`), HTML tags and parts matched by `--ignore` must be the same as in the
original. The model gets three attempts, then the sentence is left untranslated and listed in the output.

### Environment variables

```dotenv:.env
LLM_API_URL=http://localhost:11434/v1
LLM_MODEL=<model>
LLM_API_KEY=<your-api-key>
```

Options `--url`, `--model` and `--apikey` have priority over the environment, and the environment over the `.env` file in
the root directory.

## Plural forms

All forms of sentences with `msgid_plural` are translated, e.g. three forms for Czech. Their number is taken from the
`Plural-Forms` header. The header is added when it is missing or not valid, and replaced when the language of the file is
changed.

Services get the text with a real number instead of the placeholder (`2 files`, `5 files`), so they can choose the right
form, and the placeholder is put back. A sentence with plural forms therefore needs several requests.

## Custom translator

If you need to use a custom translator that behaves differently than the original translator, you have the option to use
the `--translator` parameter as follows:

```shell
./bin/potrans deepl ./tests/example-cs_CZ.po ~/Downloads \
    --translator=path/to/my/CustomTranslator.php \
    --apikey=<your-deepl-api-key>
```

PHP file should contain implementation of `Translator` interface and should return new instance:

```php
<?php
class CustomTranslator implements \potrans\translator\Translator {
  // TODO add your code
}

return new CustomTranslator();
```

Throw `\potrans\translator\RateLimitException` when the service refuses the request because of too many requests, and the
sentence will be translated again after a delay.

Throw `\potrans\translator\InvalidTranslationException` when the service returns an unusable translation. The sentence is left
untranslated, listed in the output, and the translation continues.

Classes extending `\potrans\translator\TranslatorAbstract` translate plural forms with `getTranslation()`. Other classes
can implement `\potrans\translator\PluralTranslator`, otherwise only the first form is translated.

You can find an example custom translator in the file [DeepLTranslatorEscaped.php](examples/DeepLTranslatorEscaped.php)

## Potrans development

1. Install composer `curl -s http://getcomposer.org/installer | php`
2. Run `composer install` for install all dependencies
3. Install PHP Curl extension (curl and json PHP extensions)
4. Run tests with `vendor/bin/tester tests -C` and static analysis with `vendor/bin/phpstan`

For more information about Composer, visit: https://getcomposer.org

If you get `"command not found: potrans"`, just run the command like this: `php bin/potrans` and it will run without
problems.

## Troubleshooting

#### cURL error: SSL certificate issue (Google Translate only)

You may encounter a problem caused by cURL like the following:

```text
cURL error 60: SSL certificate problem: unable to get local issuer certificate (see https://curl.haxx.se/libcurl/c/libcurl-errors.html)
```

This is due to a missing issuer certificate `cacert.pem` file, and curl won't verify SSL requests:

1. Download [http://curl.haxx.se/ca/cacert.pem](http://curl.haxx.se/ca/cacert.pem)
2. Save is somewhere, e.g. `/usr/local/etc/cacert.pem`
3. Update your `php.ini` with the following:

```ini
curl.cainfo = "/usr/local/etc/cacert.pem"
openssl.cafile = "/usr/local/etc/cacert.pem"
```

You can verify it with `phpinfo()` or `php --info`. Read more
detailed [instruction here](https://stackoverflow.com/a/32095378/355316).

## Links

* [GNU gettext utilities](https://www.gnu.org/software/gettext/manual/html_node/)
* [PHP Gettext](https://github.com/php-gettext/Gettext)

<div align="center">

![Packagist Version](https://img.shields.io/packagist/v/om/potrans?style=for-the-badge)
![Packagist License](https://img.shields.io/packagist/l/om/potrans?style=for-the-badge)
![Packagist Downloads](https://img.shields.io/packagist/dm/om/potrans?style=for-the-badge)

</div>

# PO file translator

Potrans is a PHP command line tool for automatic translation of [Gettext](https://www.gnu.org/software/gettext/) PO files
with DeepL, Google, Azure or a large language model.

**[Documentation](https://ozzyczech.github.io/potrans/)**

## Install

```shell
composer require --dev om/potrans
```

## Usage

```shell
vendor/bin/potrans deepl locale/cs.po --apikey=<your-api-key>
```

This translates missing sentences in `locale/cs.po` to Czech and writes `cs.po` and `cs.mo`. The target language is detected
from the file, all plural forms are translated.

| Command | Service | Example |
|:--------|:--------|:--------|
| [`deepl`](https://ozzyczech.github.io/potrans/deepl/) | DeepL | `potrans deepl cs.po --apikey=<key>` |
| [`google`](https://ozzyczech.github.io/potrans/google/) | Google Cloud Translation | `potrans google cs.po --credentials=credentials.json` |
| [`azure`](https://ozzyczech.github.io/potrans/azure/) | Azure Translator | `potrans azure cs.po --apikey=<key> --region=<region>` |
| [`llm`](https://ozzyczech.github.io/potrans/llm/) | Any OpenAI-compatible API, hosted or local | `potrans llm cs.po --url=<url> --model=<model>` |

See [usage](https://ozzyczech.github.io/potrans/usage/) for all options, or write a [custom translator](https://ozzyczech.github.io/potrans/custom-translator/).

## Development

```shell
composer install
vendor/bin/tester tests -C
vendor/bin/phpstan
```

The documentation is in the [docs](docs) directory, run `npm install` and `npm run dev` there for a local preview.

## License

[MIT](LICENSE)

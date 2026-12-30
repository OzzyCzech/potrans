---
title: Getting started
nav_order: 1
---

# Potrans

Potrans is a PHP command line tool for automatic translation of [Gettext](https://www.gnu.org/software/gettext/) PO files.
It writes translated PO and MO files.

## Install

```shell
composer require --dev om/potrans
```

The command is then available as `vendor/bin/potrans`. You can also clone the repository, run `composer install` and use
`bin/potrans`. PHP 8.2 or newer is required.

## Choose a service

| Command | Service | You need |
|:--------|:--------|:---------|
| [`deepl`](deepl.md) | DeepL | API key |
| [`google`](google.md) | Google Cloud Translation | Service account credentials |
| [`azure`](azure.md) | Azure Translator | Key and region |
| [`llm`](llm.md) | Any OpenAI-compatible API, hosted or local | URL and model |

You can also write a [custom translator](custom-translator.md).

## Translate a file

```shell
vendor/bin/potrans deepl locale/cs.po --apikey=<your-api-key>
```

This translates missing sentences in `locale/cs.po` from English to Czech and writes `cs.po` and `cs.mo` to the same
directory. Add a second argument to write them elsewhere:

```shell
vendor/bin/potrans deepl locale/cs.po build/locale --apikey=<your-api-key>
```

See [Usage](usage.md) for languages, plural forms and all common options.

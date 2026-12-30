---
title: Usage
nav_order: 2
---

# Usage
{: .no_toc }

1. TOC
{:toc}

```shell
vendor/bin/potrans <service> <input> [<output>] [options]
```

`<input>` is a PO file, `<output>` is a directory for the translated PO and MO files. The directory must exist, the default
is the directory of the input file.

## Common options

| Option | Description |
|:-------|:------------|
| `--from=FROM` | Source language, `en` by default |
| `--to=TO` | Target language, see [Languages](#languages) |
| `--dir=DIR` | Root directory for the `.env` file and relative paths of the input, output, `--pot` and `--prompt`, the current directory by default |
| `--force` | Translate again sentences which are already translated |
| `--only` | Write only the PO file, no MO file |
| `--wait=WAIT` | Wait between sentences, in milliseconds |
| `--no-cache` | Do not use [cached](#cache) translations |
| `--translator=PATH` | Use a [custom translator](custom-translator.md) |
| `-vv` | Print every translated sentence |

These options are supported by `deepl`, `azure` and `llm`:

| Option | Description |
|:-------|:------------|
| `--ignore=REGEX` | Do not translate parts of the text which match a regular expression |
| `--pot=PATH` | Take source texts from a POT file, useful when `msgid` contains keys instead of texts |

For example, to keep placeholders such as `%s` and `{name}`:

```shell
vendor/bin/potrans deepl cs.po --ignore='%[sd]|\{[^}]+\}'
```

## Languages

Without `--to`, the target language is taken from the `Language` header of the PO file, or from the file name (`cs.po`,
`cs_CZ.po`, `example-cs_CZ.po`). The header has priority, unless it contains the source language.

Regions which the service does not support are removed, e.g. `cs_CZ` is sent as `cs`. The `Language` header is updated to the
target language.

## Plural forms

All forms of sentences with `msgid_plural` are translated, e.g. three forms for Czech. Their number is taken from the
`Plural-Forms` header. The header is added when it is missing or not valid, and replaced when the language of the file is
changed.

Services get the text with a real number instead of the placeholder (`2 files`, `5 files`), so they can choose the right
form, and the placeholder is put back. A sentence with plural forms therefore needs several requests.

## Keys and environment variables

Keys can be set with an option, in the environment, or in a `.env` file in the root directory, in this order of priority.
See [`.env.sample`](https://github.com/OzzyCzech/potrans/blob/main/.env.sample) for all variables.

Do not commit the `.env` file or credentials to your repository.

## Errors and rate limits

A sentence is sent again after a delay when the service refuses it because of too many requests. When the translation fails,
finished sentences are saved and the command ends with an error, so you can run it again later.

## Cache

Translations are cached for one hour in `.potrans/cache` in the current directory. Add `.potrans` to your `.gitignore`.

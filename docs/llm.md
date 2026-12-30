---
title: LLM
parent: Services
nav_order: 4
---

# LLM

Translates with a large language model through an OpenAI-compatible API (`/chat/completions`), which is supported by many
hosted services and by local servers such as [Ollama](https://ollama.com/).

```shell
vendor/bin/potrans llm cs.po --url=http://localhost:11434/v1 --model=<model>
```

| Option | Variable | Description |
|:-------|:---------|:------------|
| `--url` | `LLM_API_URL` | Base URL of the API |
| `--model` | `LLM_MODEL` | Name of the model |
| `--apikey` | `LLM_API_KEY` | API key, not needed for local models |
| `--prompt` | | Path to a file with extra instructions |

All [common options](usage.md#common-options) are supported, including `--ignore` and `--pot`.

## Context and instructions

The model gets the context (`msgctxt`) and extracted comments (`#.`) of each sentence. Tone and terminology can be described
in a text file for `--prompt`:

```text
Use a formal tone. Do not translate the product name "Example".
Translate "dashboard" as "přehled".
```

## Checks of the translation

Placeholders (`%s`, `%1$s`, `%count%`, `{name}`), HTML tags and parts matched by `--ignore` must be the same as in the
original. The model gets three attempts, then the sentence is left untranslated and listed as `Skipped` in the output.

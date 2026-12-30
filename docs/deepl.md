---
title: DeepL
parent: Services
nav_order: 1
---

# DeepL

```shell
vendor/bin/potrans deepl cs.po --apikey=<your-api-key>
```

| Option | Variable | Description |
|:-------|:---------|:------------|
| `--apikey` | `DEEPL_API_KEY` | DeepL API key |

All [common options](usage.md#common-options) are supported, including `--ignore` and `--pot`.

`en` is translated as British English and `pt` as European Portuguese. Use `--to=en-US` or `--to=pt-BR` for the others.

## Getting the API key

1. Register for the [DeepL API](https://www.deepl.com/pro-api). There is a free plan with a monthly limit of characters.
2. Find the authentication key in your [account](https://www.deepl.com/pro-account/summary).

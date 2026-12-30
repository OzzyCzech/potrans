---
title: Azure
parent: Services
nav_order: 3
---

# Azure

```shell
vendor/bin/potrans azure cs.po --apikey=<your-key> --region=westeurope
```

| Option | Variable | Description |
|:-------|:---------|:------------|
| `--apikey` | `AZURE_TRANSLATOR_KEY` | Azure Translator key |
| `--region` | `AZURE_TRANSLATOR_REGION` | Region of the resource, not needed for global resources |

All [common options](usage.md#common-options) are supported, including `--ignore` and `--pot`.

`pt` is translated as European Portuguese, use `--to=pt-BR` for Brazilian Portuguese.

Azure can drop a space next to a part protected with `--ignore`.

## Getting the key

1. Create a **Translator** resource in the [Azure Portal](https://portal.azure.com/). The free tier (F0) covers 2 million
   characters per month.
2. Open **Keys and Endpoint** of the resource.
3. Copy one of the keys and **Location/Region**.

See also [pricing](https://azure.microsoft.com/en-us/pricing/details/translator/) and
[supported languages](https://learn.microsoft.com/en-us/azure/ai-services/translator/language-support).

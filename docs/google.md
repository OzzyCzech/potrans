---
title: Google
parent: Services
nav_order: 2
---

# Google

```shell
vendor/bin/potrans google cs.po --credentials=credentials.json
```

| Option | Description |
|:-------|:------------|
| `--credentials` | Path to the credentials file, `./credentials.json` by default |
| `--project` | Google Cloud project ID, taken from the credentials by default |
| `--location` | Google Cloud location, `global` by default |

[Common options](usage.md#common-options) are supported, except for `--ignore` and `--pot`.

## Getting the credentials

1. Open [Google Cloud Console](https://console.cloud.google.com/) and create a project, or select an existing one.
2. Enable the [Cloud Translation API](https://cloud.google.com/translate/docs/apis).
3. Go to [IAM & Admin](https://console.cloud.google.com/iam-admin/iam) > *Service Accounts* and click **Create service
   account**.
4. Grant it the **Cloud Translation API Editor** and **AutoML Editor** roles.
5. Create a new key of the account and download it as a JSON file.

You can also watch a [video](https://www.youtube.com/watch?v=SCyP1AN2-EE).

See also [pricing](https://cloud.google.com/translate/pricing) and
[supported languages](https://cloud.google.com/translate/docs/languages).

## SSL certificate problem

cURL can fail with this error:

```text
cURL error 60: SSL certificate problem: unable to get local issuer certificate
```

PHP does not know the certificate authorities. Download [cacert.pem](https://curl.se/ca/cacert.pem), save it e.g. to
`/usr/local/etc/cacert.pem` and set the path in your `php.ini`:

```ini
curl.cainfo = "/usr/local/etc/cacert.pem"
openssl.cafile = "/usr/local/etc/cacert.pem"
```

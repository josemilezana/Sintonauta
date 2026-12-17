# Third-party licenses and credits · Sintonauta 1.0.4

## Android client

AndroidX Activity 1.10.1, WebKit 1.13.0, AndroidX Media 1.7.0 and Media3 ExoPlayer/HLS 1.6.1 are provided by Google and the Android Open Source Project. See the [Apache 2.0 license](radio-app/assets/vendor/Apache-2.0.txt) and [dependency tree](docs/DEPENDENCIES.txt). Sintonauta's own client code is AGPL-3.0-only.

## hls.js 1.6.13 · Apache-2.0

The bundled [hls.js distribution](https://github.com/video-dev/hls.js) retains Dailymotion and Brightcove notices. See [HLS credits](radio-app/assets/vendor/HLS-LICENSE.txt) and [Apache 2.0](radio-app/assets/vendor/Apache-2.0.txt). The upstream release was checked on December 12, 2026.

- [Release archive](https://github.com/video-dev/hls.js/releases/download/v1.6.13/release.zip) SHA-256 `0212e8ab83997218c56450a424ae754c63547a8cc88f5338cce438381623a414`
- `hls.min.js` SHA-256 `7c47cd97d7a6e7b98d9623dd8ed9a6d45af4be4085e0c2001cd7175c2b4cfb07`

## PHPMailer 7.5.0 · LGPL-2.1-only

The unmodified PHPMailer, SMTP and Exception source classes and the [license](radio-app/includes/vendor/phpmailer/LICENSE) were checked against [v7.5.0](https://github.com/PHPMailer/PHPMailer/tree/v7.5.0). Preserve notices, the ability to replace this library and the rights granted by its license. See [dependency hashes](tools/dependencias.py).

## Icons and flags

Lucide and Feather paths use ISC and MIT terms. The flag-icons 7.3.2 artwork uses MIT terms. The SVG filter sprite and combined flag image retain [their notices](radio-app/docs/LICENCIAS_ICONOS_FILTROS.txt).

[Lucide](https://lucide.dev/license) · [flag-icons](https://github.com/lipis/flag-icons)

## Information sources

[Radio Browser](https://www.radio-browser.info/) dedicates its own rights in collected directory data to the public domain. Stations retain rights to their programs and branding. [Podcast Index](https://podcastindex.org/datasets#catalog) offers public exports. The importer identifies itself with a User-Agent. Avoid repetitive upstream requests. Search uses the operator's local copy.

Each provider's terms apply to audio, text, images and services. The repository excludes broadcasts, episodes and the catalog dump.

## Language codes · iso-codes 4.18.0 · LGPL-2.1-or-later

The reference version comes from `iso-codes.pc`. The reduced code and alias table was reproduced with [Debian iso-codes](https://packages.debian.org/trixie/iso-codes). See the [upstream repository](https://salsa.debian.org/iso-codes-team/iso-codes), [license](radio-app/docs/LGPL-2.1.txt), [procedure](OPERATOR.md) and [verification script](tools/tablas.py). The original dump is excluded.

- © 2001–2008 Alastair McKinstry
- © 2004–2016 Christian Perrier
- © 2005–2025 Dr. Tobias Quathamer

| File | SHA-256 |
| --- | --- |
| iso_639-2.json | `fa83810fdb59f9d84b4d58486d5e5e48e807d82a98d6a39ef0ba4fc57c2a9327` |
| iso_639-3.json | `9636ce5266053867627140ce5ada1f9aa897ca07a7501302c1b14b8d1147cdda` |
| podcast-languages.json | `e579105eba33e5a199a60d2b4b77748099c7ba86fe75135b378de78570fc7e46` |

## Podcast Index categories

The Podcast Namespace [reference](https://github.com/Podcastindex-org/podcast-namespace/blob/e480a7ae042e3357fb3418f604f7f30215fcc810/categories.json) uses [CC0 1.0](https://github.com/Podcastindex-org/podcast-namespace/blob/e480a7ae042e3357fb3418f604f7f30215fcc810/LICENSE). That dedication applies to the reference, excluding third-party shows, artwork and audio.

The 112 IDs and English names were checked for interoperability. Spanish labels and grouping came from the RadioAPP interface table. The local JSON is byte-identical to versions 0.9.0, 0.9.1 and 0.9.2. No earlier verified origin for the translations is on record. Matching the external reference establishes only the ID and name, without establishing authorship of the translations or rights to other material.

- Reference `categories.json` SHA-256 `1d29648260870165e92888c9d63c2446a94192f1de0e9b2421df7b51c65e3b6d`
- Local `podcast-categories.json` SHA-256 `48d2016215cc3b40b1e87488461ee1104239917ad054e73bffd2e040d8e6b937`

## GitHub Mark · Octicons 19.43.0 · MIT

The [repository icon](radio-app/assets/vendor/mark-github-24.svg) comes from [Octicons](https://github.com/primer/octicons). GitHub and its logo are trademarks of GitHub, Inc.

MIT License

Copyright (c) 2026 GitHub Inc.

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.


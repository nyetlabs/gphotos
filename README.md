# Google Photos dump

Drop-in PHP page that turns a Google Photos **share link** into a list of
`<img>` tags or BBCode `[img]` tags. Paste the link, copy the markup.

This is not the official Google Photos API. Shared albums are listed from
the public album page. Google can change that without notice.

## Requirements

- PHP 8.0+ with OpenSSL
- `allow_url_fopen` enabled (the usual default)

## Use

Drop `index.php` on any PHP host and open it in a browser.

In Google Photos: album → Share → create a link. Paste a URL like:

```text
https://photos.app.goo.gl/n7KqP3wLm9XsT2bY4
```

or:

```text
https://photos.google.com/share/AF1Qip...?key=...
```

The album must be shared so anyone with the link can view it. Private
library URLs and username/album names will not work.

### Options

- **Image width** — Google-hosted resize (`=w1024`). `0` keeps the original.
- **`<img>` / `[img]`** — HTML or BBCode.
- **append `<br>`** — add a `<br>` after each tag.
- **one tag per line** — newline between tags.

GET parameters: `url`, `size`, `style=html|ubb`, `br`, `lf`, `format=json`.

## Embed on another page

Username + album name cannot come back. Google no longer exposes that.

The original drop-in script can, if this PHP directory is reachable. `gphotos.js`
asks `index.php?format=json` and fills a container:

```html
<div id="gphotosGallery"></div>
<script src="gphotos.js"></script>
<script>
gphotos.load({
  containerId: 'gphotosGallery',
  url: 'https://photos.app.goo.gl/n7KqP3wLm9XsT2bY4',
  imageSize: 1024,
  ubb: false,
  br: false,
  lf: true
});
</script>
```

Set `images: true` to insert real `<img>` tags instead of copy-paste markup.
On another host, set `endpoint` to this install (for example
`https://example.com/gphotos/`).

## Limits

- Only `photos.app.goo.gl` and `photos.google.com` share URLs are fetched.
- Large albums are paginated; the dump stops at 2000 photos.
- Image URLs stay valid only while the album remains shared.
- Not affiliated with Google.

## License

[GNU General Public License v3.0 or later](LICENSE).

# synsmarts mu-plugins

The must-use WordPress plugins the synsmarts platform installs into every
WordPress site it hosts. This repository is a read-only mirror of the exact
bytes the platform ships; it exists so you can inspect, test, and verify them.

## What's here

| File | What it does |
|---|---|
| `mu-plugins/00-synsmarts-s3-uploads.php` | Loads and configures [Human Made's S3-Uploads](https://github.com/humanmade/S3-Uploads) so `wp-content/uploads` is offloaded to your site's private, KMS-encrypted S3 media bucket. It only engages when the platform has provisioned that bucket, and it defines its `S3_UPLOADS_*` constants from the environment your site runs with — it never stores credentials. When the platform sets `SYNSMARTS_DISALLOW_FILE_MODS`, the same loader defines `DISALLOW_FILE_MODS`/`DISALLOW_FILE_EDIT`, because your production site runs from an immutable image — plugin and theme changes go through your workspace and a deploy, not the admin file editor. |
| `mu-plugins/01-synsmarts-woocommerce-baskets.php` | Keeps WooCommerce baskets in the database. WooCommerce reads a basket from the object cache first, so a cache server that is away for a moment could show a shopper an old basket. The file takes the session's cache group, `wc_session_id`, out of the persistent cache and answers the filter `woocommerce_persistent_cart_enabled` with false, which switches off the second copy WooCommerce keeps with a signed-in shopper's account. A copy saved earlier is deleted when its shopper next changes or orders a basket. A signed-in shopper's basket therefore ends when they sign out. To keep that second copy, answer the filter with `true` at a priority above 10. |

Must-use plugins load from `wp-content/mu-plugins/` on every request and have
no activation step; WordPress core treats that directory as host-managed. The
platform copies these files into your built site image's
`wp-content/mu-plugins/`, and on a Composer-managed site such as Bedrock also
into `web/app/mu-plugins/`, the copies that site loads.

## Check the image your site runs

Every site image the platform builds carries the file
`.synsmarts/shims/synsmarts-mu-plugins`. It names the tag of this repository that
holds the files the build injected, byte for byte, for example
`shim-0123456789abcdef`. The name is a digest of both files, so two images with
the same files name the same tag.

The files live in the image your web servers run, and your shell and scheduled
jobs work on your workspace, which holds your own code. A deploy from Git also
copies the image's two files into your workspace, so you find them there too, but
only the image shows what your web servers run. So the build also adds a page to
the image, `synsmarts-shim-check.php`, that has a web server print that tag and
the SHA-256 of the uploads loader your site loads. Run this command from your
synsmarts shell or your own computer, with your site's address in place of
`<your-site>`:

```sh
set -- $(curl -fsS https://<your-site>/synsmarts-shim-check.php) && d=$(mktemp -d) && git clone --quiet --depth 1 --branch "$1" https://github.com/synthetic-smarts/synsmarts-mu-plugins "$d" && echo "$2  $d/mu-plugins/00-synsmarts-s3-uploads.php" | sha256sum --check
```

It prints the file's name and `OK` when the running uploads loader is the
published one. An image built before the platform added the page answers 404, and
your next deploy adds it.

This is the whole page. To check with code of your own, deploy a copy of it under
another name, in the folder your site serves, and use that name in the command.

```php
<?php
header("Content-Type: text/plain");
header("Cache-Control: no-store");
$root = is_dir(__DIR__ . "/.synsmarts") ? __DIR__ : dirname(__DIR__);
$content = __DIR__ . (is_dir(__DIR__ . "/app/mu-plugins") ? "/app" : "/wp-content");
readfile($root . "/.synsmarts/shims/synsmarts-mu-plugins");
echo hash_file("sha256", $content . "/mu-plugins/00-synsmarts-s3-uploads.php"), "\n";
```

## Read-only mirror

Development happens in the synsmarts platform monorepo; every change there is
automatically published here, and each publish records the source commit.
Pushes and pull requests to this repository are not accepted — anything
pushed here directly is overwritten by the next publish. Bug reports and
questions are welcome as issues.

## License

GPL-2.0-or-later (see `LICENSE`). The uploads loader requires S3-Uploads, which is
GPL-licensed.

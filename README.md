# synsmarts mu-plugins

The must-use WordPress plugins the synsmarts platform installs into every
WordPress site it hosts. This repository is a read-only mirror of the exact
bytes the platform ships; it exists so you can inspect, test, and verify them.

## What's here

| File | What it does |
|---|---|
| `mu-plugins/00-synsmarts-s3-uploads.php` | Loads and configures [Human Made's S3-Uploads](https://github.com/humanmade/S3-Uploads) so `wp-content/uploads` is offloaded to your site's private, KMS-encrypted S3 media bucket. It only engages when the platform has provisioned that bucket, and it defines its `S3_UPLOADS_*` constants from the environment your site runs with — it never stores credentials. When the platform sets `SYNSMARTS_DISALLOW_FILE_MODS`, the same loader defines `DISALLOW_FILE_MODS`/`DISALLOW_FILE_EDIT`, because your production site runs from an immutable image — plugin and theme changes go through your workspace and a deploy, not the admin file editor. |

Must-use plugins load from `wp-content/mu-plugins/` on every request and have
no activation step; WordPress core treats that directory as host-managed. The
platform copies this file into your built site image at
`wp-content/mu-plugins/00-synsmarts-s3-uploads.php`.

## Verify the published bytes

The `mu-plugins/` tree in any tag of this repository is byte-identical to
the directory the platform injects into your site's runtime image at build
time. To compare two published versions, or your own copy of the file:

```sh
d=$(mktemp -d) && git clone --quiet --depth 1 --branch <tag> \
  https://github.com/synthetic-smarts/synsmarts-mu-plugins "$d" \
  && diff -r "$d/mu-plugins" <path-to-your-copy> \
  && echo "verified: identical"
```

The loader ships inside your production image at
`wp-content/mu-plugins/00-synsmarts-s3-uploads.php`. Your managed-shell
workspace holds your own code, so the injected copy is not there — it lives
only in the built image your production pods run. Tags are re-pointed if a
mirror is ever reconverged after tampering.

## Read-only mirror

Development happens in the synsmarts platform monorepo; every change there is
automatically published here, and each publish records the source commit.
Pushes and pull requests to this repository are not accepted — anything
pushed here directly is overwritten by the next publish. Bug reports and
questions are welcome as issues.

## License

GPL-2.0-or-later (see `LICENSE`). The loader requires S3-Uploads, which is
GPL-licensed.

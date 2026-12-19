# wesleybrown.co.uk

Code for Wesley Brown's photography site.

## wb-theme/

The WordPress theme "Wesley Brown" (currently 4.3.0). It includes the galleries, photo viewer, Quick Post, Quick Rename, header search, the blog layout and the WooCommerce print shop. It needs no Elementor, Envira or Revolution Slider.

To install: zip the `wb-theme` folder, then in WordPress go to Appearance > Themes > Add New > Upload Theme and choose "Replace current with uploaded". Purge the cache afterwards.

Each change bumps the version in three places: `WBT_VERSION` in `functions.php`, `Version:` in `style.css`, and `readme.txt`.

## daily-social-share/

The "Daily Social Share" plugin (currently 1.8.0): daily posts to the Facebook Page and Instagram. It only ever posts images that have been approved; "Post now" with its confirmation is the one approved shortcut.

To install: zip the `daily-social-share` folder and upload it under Plugins > Add New > Upload Plugin.

## wb-connect/

The "WB Connect" plugin. Two jobs:

- **Push to live.** Every push to `main` runs `.github/workflows/deploy.yml`, which zips the three folders and posts them to the site, signed with the `WB_DEPLOY_SECRET` repository secret. The site checks the signature, checks every PHP file parses, backs up what it is about to replace (last 5 kept in `wp-content/wbc-backups/`), installs, then loads the home page and blog. If either breaks, the previous version is put back and the job fails. No GitHub token is stored on the site, and the secret does not expire.
- **Claude connector.** A private address (Settings > WB Connect) that the Claude app can be given as a custom connector. It can read the site's content, galleries, media, settings (never keys), the social queue, the error log and deploy history; it can roll back a deploy and edit photo titles/alt text and SEO fields. It cannot approve or post anything to social media.

Bump the plugin's version in `wb-connect.php` (header and `WBC_VERSION`) when it changes.

## Secrets

No API keys or tokens live in this code. The OpenAI key and the Meta app details are saved in WordPress settings on the site and must never be committed.

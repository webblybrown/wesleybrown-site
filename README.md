# wesleybrown.co.uk

Code for Wesley Brown's photography site.

## wb-theme/

The WordPress theme "Wesley Brown" (currently 4.3.0). It includes the galleries, photo viewer, Quick Post, Quick Rename, header search, the blog layout and the WooCommerce print shop. It needs no Elementor, Envira or Revolution Slider.

To install: zip the `wb-theme` folder, then in WordPress go to Appearance > Themes > Add New > Upload Theme and choose "Replace current with uploaded". Purge the cache afterwards.

Each change bumps the version in three places: `WBT_VERSION` in `functions.php`, `Version:` in `style.css`, and `readme.txt`.

## daily-social-share/

The "Daily Social Share" plugin (currently 1.8.0): daily posts to the Facebook Page and Instagram. It only ever posts images that have been approved; "Post now" with its confirmation is the one approved shortcut.

To install: zip the `daily-social-share` folder and upload it under Plugins > Add New > Upload Plugin.

## Secrets

No API keys or tokens live in this code. The OpenAI key and the Meta app details are saved in WordPress settings on the site and must never be committed.

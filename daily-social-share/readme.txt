=== Daily Social Share ===
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPL-2.0-or-later

Shares one approved image a day from the media library to Facebook and Instagram.

== What it does ==

* Media Library: tick "Use on social sharing" on any image (attachment details
  panel, the Social column in list view, or the bulk actions). Envira Gallery
  images live in the media library, so they are covered too.
* Social Share > Schedule: the next 30 days, one image per day, rotating through
  the ticked images (least recently used first). Each has a post written by
  OpenAI, built around the image title, plus hashtags.
* Settings has an "Add to every post" box for your website and social links.
  They are written into every post, above the hashtags, so you see them in the
  text you approve. Change the box and every unsent post is updated.
* Every post goes to both Facebook and Instagram. Either can be switched off
  in Settings.
* "Post now" sends any post straight away (it asks first), handy for testing.
* Newly ticked images come straight in: they take the place of repeated,
  not-yet-approved images on the schedule.
* Edit the text, change the date, drag to reorder, swap for a different image.
* Nothing is posted until you press Approve. Unapproved days are simply skipped
  and the image comes round again later.
* Each day at the time you set, the approved post goes to Facebook and Instagram.
* Every Sunday at 8pm (site time) you get an email reminding you to log in.

== Install ==

1. Plugins > Add New > Upload Plugin, choose the zip, activate.
2. Social Share > Settings: add the OpenAI key and the Facebook details (below).
3. Check Settings > General > Timezone is set to your own (e.g. London).
4. Tick some images in the Media Library, then open Social Share > Schedule.

== OpenAI ==

Create an API key at platform.openai.com (API billing is separate from a
ChatGPT subscription) and paste it into Settings. The model name is a setting;
change it to any chat model your key can use.

== Facebook and Instagram ==

You need:

* A Facebook Page you are an admin of.
* An Instagram Professional (Business or Creator) account linked to that Page.

Then:

1. Go to developers.facebook.com, create an app (Business type) and add the
   products/use cases for managing a Page and for Instagram.
2. Get a Page access token with these permissions:
   pages_show_list, pages_read_engagement, pages_manage_posts,
   instagram_basic, instagram_content_publish.
   The most durable way is Meta Business Settings > Users > System users:
   create a system user, give it your Page and Instagram account as assets,
   and generate a token for your app with those permissions (it does not
   expire). The quick way is the Graph API Explorer, but those tokens expire
   unless exchanged for a long-lived one.
3. Switch the app to Live mode, otherwise posts may only be visible to you.
4. In Social Share > Settings paste the Page ID and token, Save, then press
   "Check connection". It confirms the Page and fills in the Instagram ID.
5. On the Schedule screen approve one post and press "Post now" to test.

== Good to know ==

* Instagram only accepts JPEG images, under 8 MB, with a shape between 4:5
  (portrait) and 1.91:1 (landscape). The schedule warns you about images that
  will not pass. Facebook is less fussy.
* Images must be reachable from the public internet (Meta fetches them by URL),
  so this will not post from a password-protected or local site.
* WordPress runs scheduled jobs when someone visits the site. On a quiet site,
  set up a real cron job to call wp-cron.php every 15 minutes (most hosts have
  a "cron jobs" screen) so the 9am post and 8pm email are on time.
* The reminder uses WordPress's normal email. If site emails tend to go to
  spam, an SMTP plugin fixes that.
* Deleting the plugin removes its schedule, settings and tick boxes.

== If scheduled posts do not go out ==

The Schedule screen has an "Automatic posting" panel that says which of these
is the problem.

1. The token has expired. Tokens from the Graph API Explorer last an hour or
   two. In Settings, enter your App ID and App secret, paste a fresh token,
   save, and press "Make the token permanent".
2. The hourly check is not running. On a cached site WordPress's scheduler is
   rarely triggered. Add a scheduled task (cron job) in your hosting control
   panel that loads https://YOUR-SITE/wp-cron.php?doing_wp_cron every
   15 minutes.
3. The post was not approved. Only approved posts are sent.

== Sharing to your own Facebook profile ==

Facebook does not let any app post to a personal profile, only to Pages. So
once a post has gone out to your Page, the Schedule screen shows "Share to
my own Facebook" on it (and under "Recently sent" for the last seven). It
opens Facebook with the Page's post ready to share: choose your profile and
press Post.

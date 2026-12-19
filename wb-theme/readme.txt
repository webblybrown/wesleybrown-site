=== Wesley Brown (theme) ===
Version: 4.3.0
Requires at least: 5.8
Requires PHP: 7.4

A theme for an urban explorer, traveller and photographer. It needs no page
builder, no gallery plugin and no slider plugin.

== What you get ==

* Your logo: the theme uses the logo already uploaded to the site (it carries
  over from the previous theme; change it in Customize > Site Identity).
* Header: logo, menu, and Contact drawn as a button. The Photography menu
  shows the gallery covers.
* Home page: your photographs full screen with the statement of who you are,
  then "Just added" (a line of the 20 newest gallery photographs that scrolls
  sideways: it drifts on its own until touched, and can be dragged, swiped
  or moved with the arrows), then the galleries and latest explores.
* Motion: sections rise into view as you scroll, photographs fade in as they
  load, page titles slide in, and pages cross-fade into each other. All of it
  is switched off automatically for visitors who ask for reduced motion.
* Gallery pages: the photos start near the top of the page. A bar that stays
  in view lets visitors jump between galleries and switch between three
  layouts: Columns, Rows and Grid. The photo viewer has a film strip of the
  whole gallery, a slideshow, full screen, keyboard arrows and swipe.
* Contact page: a two-column page with its own form (no form plugin needed).
* Footer: an invitation to get in touch, a strip of favourite photographs,
  then galleries, latest explores and social links.
* Each gallery and report is tinted with the colour of its lead photograph.
* Fonts are stored in the theme (Archivo Black and Bitter, open licences), so
  nothing is loaded from other sites.

== Built for search engines ==

* One clear main heading on every page; the home page heading and introduction
  are real text you can edit (Galleries > Settings > Wording).
* Breadcrumbs on every page, with structured data. If breadcrumbs are switched
  on in Rank Math, Rank Math's are used instead.
* Gallery pages carry "ImageGallery" structured data naming you as the creator
  of each photograph.
* Every photograph gets alt text: its own if set, otherwise its title,
  otherwise "<gallery> photograph by <site name>".
* A gallery's page uses the gallery cover as its featured image when it has
  none, so shares and search results show a real photograph.
* Every photograph in a gallery has its own address (…/landscapes/#photo-12)
  for sharing.
* No jQuery or outside libraries on the public pages; images load as needed in
  the right size for the screen.
Rank Math keeps handling titles, descriptions and the sitemap as before.

== Install without risk ==

1. Appearance > Themes > Add New > Upload Theme, choose the zip, Install.
   (If an older version is installed, choose "Replace current with uploaded".)
2. Press "Live Preview" to see the site in the new theme while visitors still
   see the old one.
3. When happy, press Activate. Switching back is one click on the old theme.

== Set up, in this order ==

1. Appearance > Menus > Manage Locations: set "Main menu" to your menu.
   Optional: a small menu of Facebook / Instagram / 500px links set as
   "Social links (footer)".
2. Galleries > Import from Envira > Import all Envira galleries.
   Do this while Envira's data is still in the database (Envira itself can be
   on or off). Each gallery is copied with its photos in the same order and
   linked to its page. Check the counts, order and pages in the result table.
3. Star the photos you want in the home page slider (in a gallery's photo
   board, or in the Media Library). Until you star some, the slider shows each
   gallery's cover.
4. Galleries > Settings: choose the gallery layout and thumbnail size visitors
   see first, check the wording (home page headline, introduction, footer),
   and set where contact messages are sent.
5. Purge the site cache.

== Switching Elementor and Envira off ==

The home page and every gallery page are drawn by the theme itself. They do
not use the page's Elementor layout or any Envira shortcode.

Once the import is checked:
1. Deactivate Envira Gallery and Slider Revolution. Check the site.
2. Deactivate Elementor. Check these, which still use their own content:
   * Contact page: the page at /contact/ uses the theme's own layout and
     form, so it does not depend on Elementor or WPForms. Send yourself a
     test message. (To keep a WPForms form instead, paste its shortcode in
     Galleries > Settings > Contact page.)
   * Blog posts: WordPress keeps a plain copy of Elementor content (text and
     images), which is what will show. Check a few posts read correctly.
3. When happy, delete the plugins.

== Managing galleries ==

Galleries > All galleries shows each gallery with its cover, photo count and
page. Click one to open its photo board:

* Add photos (at the start, or at the end)
* Drag to reorder; the first photo is the cover and sets the page's colour
* Star = show in the home page slider
* Cross = take out of this gallery (the photo stays in the Media Library)
* Newest uploads first / Reverse order
* "Show on this page" chooses the page the gallery appears on
* Introduction: a sentence or two above the photos (good for search engines)

To make a new gallery page: Pages > Add New (just a title), then Galleries >
Add new, add photos and choose that page.

To put a gallery inside a blog post, use its shortcode ("Use inside a blog
post" on the gallery's screen).

== Contact form ==

Messages are emailed to the address in Galleries > Settings > Contact page
(the site admin address if left empty). The form blocks robots without
asking visitors to solve anything. It uses WordPress's normal email, so if
site emails tend to go missing, an SMTP plugin fixes that.

== Quick Post ==

Quick Post (in the admin menu) is the fast way to get new work onto the site.

1. Tell it about the photographs in one box, in your own words (the place,
   when you went, what it was like). It works out the place, location and
   date from that; open "Details" to check or change them.
2. Drop in the photographs. One at a time, each is looked at by the AI, given a
   file name that describes it (place + what it shows + location), a title and
   alt text, and uploaded under that name. Correct any that are wrong.
3. Press "Write the draft post". You get a draft with a search-friendly title,
   address, search description and focus phrase (filled into Rank Math), the
   text, the photographs, tags, and a link to the gallery you chose. A short
   search engine check shows anything weak.

"Fill in background" lets the AI add history about the place that you did not
mention. Everything it adds is listed for you to check, because it can be
wrong. Untick it and the draft only says what you wrote.

Nothing is published until you publish it.

It uses the OpenAI key saved in the Social Share plugin, or one saved under
Galleries > Settings. Each photograph and each post is a small paid request
to OpenAI on your own account.

== Quick Rename ==

Media > Quick Rename lists your photographs with their title, description
(alt text) and file name as boxes you can type straight into. It opens on the
photographs whose titles are really file names (WB_07355, watermarked-...,
default); "All photographs" shows everything.

* Type, then press Enter or Save. "Save all changes" saves every changed row.
* "Suggest" has the AI look at the photograph and propose all three; nothing
  is saved until you save it. Fill in the box at the top (what and where the
  photographs are) so suggestions can name the place: the AI cannot tell where
  a photograph was taken from the picture alone.
* In the Media Library list view, each image has a "Quick rename" link, and
  there is a "Quick rename" bulk action for the ones you tick.

Renaming a file renames every size of it on the server, updates WordPress's
records, corrects the address wherever it appears in posts and pages, and
forwards the old address to the new one so existing links and search results
keep working. Galleries, featured images, the slider and social sharing all
refer to photographs by number, not file name, so they are unaffected.
Content stored by Elementor is not rewritten.

Take a backup before a big renaming session: file renames cannot be undone
from this screen (though you can rename a file back).

== Large photographs between the text ==

Quick Post can place three large photographs between the paragraphs of the
draft (tick box in step 3; needs four or more photographs). They are chosen at
random from the post's own photographs every time the post is opened, never
repeat on the page, and never repeat the lead image. All the photographs
still appear as a gallery at the end of the post.

In any post you can add one yourself with the shortcode [wb_feature]. It uses
the photographs uploaded to that post; [wb_feature ids="12,15,19,22"] names
the set instead.

The featured image is chosen in Quick Post with "Make featured image" on a
photograph, or on step 3, where any other image in the Media Library can be
chosen instead (it does not have to be one of the post's photographs).
After the draft exists, change it in the post editor under "Featured image".

== Arranging the post ==

After "Write the post", step 4 shows the post as separate pieces: each
heading, each paragraph and each large photograph. Move a piece with its
arrows (or drag it with a mouse), edit its words, remove it with the cross,
or add your own paragraph, heading or large photograph. The gallery of all
the photographs is always last.

"Write another section" adds more text: type what it should be about, or
leave the box empty and it chooses. The new section arrives at the end for
you to move. Anything it adds from its own knowledge joins the list to check.

"Save as a draft post" creates the draft. Saving again from the same screen
updates that draft rather than making another.

== Photographs from the Media Library ==

In step 2 of Quick Post, "Choose from the Media Library" adds photographs that
are already on the site, alongside or instead of new uploads. They keep their
titles and file names unless you press "Name it for me" on one. Taking one off
the list never deletes it from the library.

== Large photographs: landscape, 16:9 ==

The large photographs between the text are only ever landscape ones, shown in
a 16:9 frame so they are all the same shape (a 3:2 photograph loses a thin
strip top and bottom). Portrait and square photographs still appear in the
gallery at the bottom.

== Blog and categories ==

The blog page lists every post, whatever its category. Above the list is a
row of categories ("All", then each category with its number of posts).
Choosing one swaps the list in place; each category also has its own address,
which is what search engines index. The row stays in view as you scroll, and
the same row appears on every category page.

Which page is "the blog": the Posts page chosen in Settings > Reading if you
have set one. Otherwise the theme uses a page whose address is /blog/,
/explores/, /reports/ or /journal/ and fills it with the posts. If you have
neither, create a page called "Blog" (leave it empty) and it will be used.
Any other page can be made a blog page with the "Blog (all posts)" template.

Point your menu's Blog item at that page rather than at one category.

"Clear and start a new post" (at the top of Quick Post, and under a saved
draft) empties the screen for the next post. It deletes nothing: a saved
draft stays a draft and uploaded photographs stay in the Media Library.

== Assigning photographs to galleries from the Media Library ==

Every image in the Media Library has a tick box for each gallery on the main
menu, in menu order (if the menu has no galleries yet, all galleries show):

* List view: a "Galleries" column with the tick boxes. They save the moment
  you tick them, so you can work down the page quickly.
* Grid view: click an image and the tick boxes are in its details panel.

Ticking puts the photograph at the start of that gallery; unticking takes it
out (it stays in the Media Library). The rest of the gallery keeps its order.

== Quick Post: steps and ideas ==

Quick Post now shows one step at a time: (1) say what the photographs are,
(2) add them, (3) choose the options and write, (4) arrange and save. The
photograph step stays locked until step 1 has something in it, because the
photographs are named after what you wrote.

"Suggest ideas" on step 1 looks through the photographs that are not in a post
yet and sorts them into sets, with a post idea for each:

* Film: a film name (Portra, HP5, Tri-X, Ektar, CineStill and so on) found in
  the title, caption, description, alt text, keywords or file name; or a file
  that says it came from a lab scanner (Noritsu, Frontier, Epson, Plustek).
* Camera: the camera model saved inside the file. Film scans do not usually
  carry the film camera, so put it in the title or keywords if you want it
  grouped.
* Same day, same gallery, and (with an OpenAI key) sets the AI spots from
  the titles.

"Start this post" loads the set's photographs (the newest 30) and a starting
line; add what only you know and carry on.

== Quick Rename: change a title and the rest follows ==

With the tick box at the top on (it is by default), changing a title and
leaving the box (or pressing Enter) renames the file after the title, has the
AI rewrite the description to agree with it, and saves the row. A file name or
description you typed yourself since the last save is left as you typed it.
Without an OpenAI key the description is set to the title if it was empty.

== Instagram and Facebook ==

Galleries > Settings > "Instagram and Facebook": enter your Instagram @name
and your Facebook page address. They then appear:

* in the header beside the menu (and at the bottom of the phone menu);
* in a large "Follow along" band above the footer on every page;
* in the footer's Follow column;
* to search engines, as accounts belonging to this site (home page data).

Either place can be switched off, and the band's line of text can be changed.

== The menu ==

A menu item whose drop-down lists gallery pages opens as a panel the full
width of the header, showing each gallery's cover. Other drop-downs are a
small list under the item. With a mouse, pointing opens a drop-down; on a
touch screen, a tap opens it, a tap elsewhere closes it, and (where the item
is itself a page) a second tap goes to that page.

== "Just added": month and year ==

Each photograph in the "Just added" line carries a month and year: when it
was taken, read from the file, or "Added <month year>" when the file has no
date (film scans, for instance). Galleries > Settings > Home page sections
switches this to the month it was added, or off.

A gallery attached to the home page itself (the old slider's "Home" gallery)
is no longer treated as a gallery: it is left out of the tiles, "Just added",
the footer and the Media Library tick boxes. It can be put in the bin under
Galleries; the photographs stay in the Media Library.

== Quick Post: back-dating older content ==

Step 1 has "When did this happen?". Leave it empty for a normal post. Pick a
past date and:

* the post is dated that day, and keeps the date when you publish the draft,
  so it sits in the right place in the blog;
* photographs uploaded in Quick Post for that post are dated the same day, so
  they do not appear under "Just added" on the home page. Photographs picked
  from the Media Library keep the date they already have.

The dates change when you press "Save as a draft" (or save changes).

== How uploads are named ==

Quick Post uses every clue that comes with a photograph:

* the place worked out from what you wrote;
* the folder it came from, when the browser says (a folder dropped onto the
  box, or "Choose a whole folder" where the device offers it). Folders such
  as "Export", "JPEG" or "Downloads" are skipped in favour of the one above;
* the words in its own file name ("Browning Barracks mess hall-2.jpg" keeps
  "mess hall"; "IMG_4032.jpg" has nothing to keep);
* the title, caption and keywords saved inside the file (Lightroom writes
  these on export if you fill them in).

The AI is given the same clues when it looks at the photograph, so its file
name, title and description use your names for places and rooms.

Anywhere else in the Media Library, an image uploaded under a camera number
is renamed after the title saved inside it, if it has one.

== Quick Post: making the search engine changes ==

After saving a draft, anything the search engine check marks "Could be
better" can be put right with "Make these changes for me": it rewrites the
title, the search description and the first paragraph as needed, writes
another section if the post is short, then saves the draft again and re-runs
the check. It changes wording only, never facts, and everything it changed
is listed and stays editable. Linking to a gallery and adding photographs
are left to you.

== Quick Post: carrying on with a draft, and speaking ==

Drafts made in Quick Post can be opened in it again until they are published:
they are listed under "Carry on with a draft" on step 1, and the Posts list
has "Open in Quick Post" under each one. The words, photographs, featured
image, category and date all come back. Anything added to the draft in the
post editor that Quick Post has no piece for (an image block, a list) would
be removed on saving from here; it warns you first.

"Speak it instead" under the box on step 1 records you talking (up to five
minutes), sends the recording to OpenAI to be written down, and adds the
words to the box. It needs the OpenAI key and the site allowed to use the
microphone. The recording is not kept on the site.

== Quick Post: one post for several visits ==

On step 2, "Been more than once?" splits the photographs by visit:

* "Sort into visits by date taken" reads the date saved in each file and
  groups photographs taken within three weeks of each other as one visit,
  named by month and year. Photographs with no date in the file (scans, some
  exports) go in the first visit; move them with the menu on the photograph.
* "Add a visit" makes one by hand. New uploads and library picks go into the
  visit marked "New photographs go here". Each visit has a "when" and a box
  for notes particular to that trip.

When the post is written, each visit gets its own section, followed by that
visit's photographs as their own gallery (a movable piece on step 4). The
gallery at the very end then holds only photographs that are not in a
visit's gallery. The visits are saved with the draft and come back when it
is reopened.

A post that covers several visits is written long: a fuller introduction, a
substantial section for every visit, and a closing section that compares
them (1,000 words or more with "Fill in background" ticked). Writing one can
take two or three minutes.

== Blog layout ==

A post opens with its title, summary and details beside the featured
photograph, half and half. The text runs in one centred column; large
photographs are only a little wider than the text, and galleries inside a
post use smaller thumbnails. The first letter is a drop capital, headings
carry a short amber bar, and a thin line across the top of the screen fills
as you read. The blog page shows the newest post across the top and the rest
as even cards, three to a row on a wide screen.

== Quick Post: the upload list ==

Adding photographs opens an upload list above the photographs: one line per
photograph with its picture, name, a progress bar and percentage, and what
is happening to it (waiting, uploading, being named, done, or why it
failed). The bar at the top shows the whole batch. The cross on a line
removes that photograph whatever stage it is at: not uploaded if it is
waiting, stopped if it is on its way, deleted again if it has finished.
Finished lines clear themselves a few seconds after the batch is done;
failures stay until dealt with.

== Photograph search ==

"Search" in the header opens a panel under it. Results appear as you type
(no page reload): photographs whose title, caption, description, alt text or
file name contains every word typed, newest first, up to 36. A matching
gallery name is offered as a link above them. Tapping a photograph opens it
in the same viewer as the galleries, and you can swipe through the results.
Only photographs the public can already see are searched: those in a
gallery or attached to a published post.

The better your titles and descriptions, the better the search: Quick
Rename and Quick Post both feed it.

== Selling prints (needs WooCommerce) ==

Galleries > Prints:

1. Tick "Sell prints", give A4 and A3 a price, save.
2. Press "Set up delivery in WooCommerce". It writes three delivery zones
   into WooCommerce: UK mainland (flat rate, or free over the order value),
   the rest of the UK (flat rate only: Scottish islands and some Highlands
   postcodes, Northern Ireland, Isle of Wight, Scilly, Isle of Man, Channel
   Islands), and everywhere else (one worldwide rate). The amounts on that
   screen can be changed and the button pressed again.

On the site, every photograph in a gallery or a published post then has
"Buy a print" in the photo viewer. It opens a panel showing the photograph
on its sheet of paper, the sizes and prices, how many, and the delivery
terms. Added prints go into the WooCommerce basket; a Basket link appears in
the header.

There is one hidden WooCommerce product called "Print". Every print sold is
a line of it, carrying the photograph and the size, so there are no
thousands of products to manage. Do not delete it. Each order line names the
photograph, the size and the file, and the order screen has a button to open
the full-size photograph to print from.

Payment methods, tax, emails, terms and returns are set in WooCommerce
itself.

== The blog page shows everything ==

/blog/ lists every post, newest first, with the category filter above it
("All" first, then each category with its count). No page needs to be made
for it. A menu item called "Blog" that was pointing at a single category now
goes there instead. If you later make your own Blog page (or set a Posts
page), that takes over.

== Sharing, and "Just added" ==

Every blog post ends with "Share this": Share on Facebook (opens Facebook's
own share window, where you choose your profile, a group or a page and
press Post), the device's share sheet where there is one, and Copy link.
Facebook does not let a website post to a personal profile by itself, so
the last tap is always yours.

"Just added" on the home page now includes photographs uploaded for a
published blog post, not only those in a gallery. A post that was
back-dated in Quick Post keeps its photographs out, as before.

"Just added" shows your latest uploads, the most recent upload first,
leaving out photographs TAKEN more than 30 days ago (the number can be
changed under Galleries > Settings > Home page sections). So a post written
today about a trip years ago does not put its photographs there, and
whatever you uploaded last leads the line. A file with no date saved in it
counts as recent unless it sits in a post whose other photographs are old.
With nothing recent the section is not shown.

Deployed from GitHub by WB Connect.

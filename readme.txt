=== LeadTray ===
Tags: forms, leads, contact form
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Build forms, place them with a shortcode and save every lead on your website, in a Google Sheet or both.

== How to use it ==

1. LeadTray > Forms > Add form. Add fields and save.
2. Paste the form's shortcode on a page: [leadtray form="contact"]
3. LeadTray > Settings: enter the address that receives new leads.
4. Optional: a dropdown can open a page after sending. In the field, tick "Open a different page for each option after sending" and write the page beside each option, such as /page/
   With "Where the message appears" set to "In place of the form", the form is hidden after sending and an animated check mark and your thank-you message are shown. CSS variable --leadtray-success sets its color.
5. Leads appear in LeadTray > Leads.

6. Optional: LeadTray > Settings > Where leads are saved: add new leads to a Google Sheet. The steps are on that screen.

In a theme template: <?php echo do_shortcode( '[leadtray form="contact"]' ); ?>

== Data ==

Three tables, with the site's table prefix:

* leadtray_forms: each form as JSON (steps > fields > conditions).
* leadtray_leads: each lead with its labels and types, so it stays readable after a form changes.
* leadtray_rate_limits: attempts per visitor. IP addresses are stored only as keyed hashes.

With a Google Sheet, new leads are sent to Google in the background with a Google service account. WP-Cron must work: the website calls itself, or a server task calls wp-cron.php. A lead that cannot be sent waits in the database and is tried again. Its key is stored encrypted and is removed when the plugin is deleted.

Leads are readable only on the admin pages, by users who can manage options. Deleting the plugin keeps the data unless "Delete everything" is chosen in the settings.

== For developers ==

* Action leadtray_lead_saved ( int $lead_id, array $form ): after a lead is saved.
* Filter leadtray_email_brand ( array $brand ): name, color, logo (PNG or JPG address) and logo_width of the emails.
* Filter leadtray_client_ip ( string $ip ): the visitor's address for rate limiting. Needed when the site is behind a proxy that hides visitor addresses; otherwise all visitors share one limit.

== Changelog ==

= 1.0.0 =
* First version.

=== LeadTray ===
Tags: forms, leads, contact form
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Build forms, place them with a shortcode and keep every lead in your own database.

== How to use it ==

1. LeadTray > Forms > Add form. Add fields and save.
2. Paste the form's shortcode on a page: [leadtray form="contact"]
3. LeadTray > Settings: enter the address that receives new leads.
4. Optional: a dropdown can open a page after sending. In the field, write one line per option: Option => /page/
5. Leads appear in LeadTray > Leads.

In a theme template: <?php echo do_shortcode( '[leadtray form="contact"]' ); ?>

== Data ==

Three tables, with the site's table prefix:

* leadtray_forms: each form as JSON (steps > fields > conditions).
* leadtray_leads: each lead with its labels and types, so it stays readable after a form changes.
* leadtray_rate_limits: attempts per visitor. IP addresses are stored only as keyed hashes.

Leads are readable only on the admin pages, by users who can manage options. Deleting the plugin keeps the data unless "Also delete all forms, leads and settings" is ticked in the settings.

== For developers ==

* Action leadtray_lead_saved ( int $lead_id, array $form ): after a lead is saved.
* Filter leadtray_client_ip ( string $ip ): the visitor's address for rate limiting. Needed when the site is behind a proxy that hides visitor addresses; otherwise all visitors share one limit.

== Changelog ==

= 1.0.0 =
* First version.

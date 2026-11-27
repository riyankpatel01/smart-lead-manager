# 📇 Smart Lead Manager: WordPress Plugin

A lightweight WordPress plugin that **captures leads with a contact form shortcode** and lets you **manage them from a clean admin dashboard**. It handles statuses, internal notes, search, filters and CSV export, and needs no third-party services.

![WordPress](https://img.shields.io/badge/WordPress-5.8+-21759B?logo=wordpress&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-7.4+-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/license-GPLv2+-blue)

## ✨ Features

**Front end**
- `[slm_contact_form]` shortcode you can drop into any page, post or widget
- Responsive form styling, with CSS loaded only on pages that use the form
- **Spam protection**: honeypot field, minimum fill time and per-IP rate limiting (5 per hour)
- Email notification to the site admin, with Reply-To set to the lead's address

**Admin dashboard** (*Leads* menu)
- Stat cards and status tabs: **New → Contacted → Qualified → Won / Lost**
- Search by name, email, phone or subject, with pagination
- Single lead view with full details, status update and **internal notes**
- **CSV export** of the current filtered list (Excel-friendly UTF-8, protected against formula injection)
- Unread "new leads" counter bubble in the admin menu

## 🔒 Security & WordPress Best Practices

- Nonces on every form and action (`wp_nonce_field`, `check_admin_referer`)
- Capability checks (`manage_options`) on every admin action
- All input sanitized (`sanitize_text_field`, `sanitize_email`, …) and all output escaped (`esc_html`, `esc_url`, `esc_attr`)
- All SQL goes through `$wpdb->prepare` / `$wpdb->insert`, with `ORDER BY` columns whitelisted
- Safe redirects with `wp_validate_redirect` / `wp_safe_redirect`
- Custom table created with `dbDelta`, with a schema version stored for future upgrades
- Clean uninstall: removes the table and options
- Translation-ready (`smart-lead-manager` text domain)

## 🗂️ Structure

```
smart-lead-manager/
├── smart-lead-manager.php        # Plugin bootstrap
├── uninstall.php                 # Cleanup on delete
├── assets/css/slm-form.css       # Front-end form styles
└── includes/
    ├── class-slm-db.php          # Table install + queries
    ├── class-slm-form.php        # Shortcode + submission handler
    └── class-slm-admin.php       # Admin pages, actions, CSV export
```

## 🚀 Installation

1. Download this repository as a ZIP (**Code → Download ZIP**), or clone it into `wp-content/plugins/smart-lead-manager`.
2. In WordPress go to **Plugins → Add New → Upload Plugin**, upload the ZIP and activate it.
3. Add the form to any page:

```
[slm_contact_form]
```

Optional attributes:

```
[slm_contact_form title="Request a quote" button="Get my quote" show_phone="no"]
```

4. View and manage submissions under **Leads** in the admin menu.

## 🧩 Developer Hooks

```php
// Send notifications to a different address
add_filter( 'slm_notification_email', fn() => 'sales@example.com' );

// Push new leads to a CRM, Slack, etc.
add_action( 'slm_lead_created', function ( $lead_id, $data ) {
    // $data: name, email, phone, subject, message, source_url, ip_address
}, 10, 2 );
```

## 🛣️ Roadmap

- [ ] Settings page (notification email, rate limit, required fields)
- [ ] Bulk actions (status change, delete)
- [ ] Gutenberg block for the form
- [ ] REST API endpoint for headless sites

## 📄 License

GPL-2.0-or-later, the same license as WordPress.

---
Built by [Riyank Patel](https://github.com/riyankpatel01) · [Portfolio](https://riyankpatel01.github.io)

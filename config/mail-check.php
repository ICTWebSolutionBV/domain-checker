<?php

/*
 * Knowledge tables of the mail-security check. The team may extend them: add a service under `services`, then point
 * MX hosts and SPF includes at its key. Patterns use `*` as a wildcard (Str::is), matched against lowercase hosts.
 * Keep `initials` and `color` in step with `services` in resources/js/composables/useMailCheckMeta.js.
 */

return [
    // key => display data, the SPF include we suggest for it, and the DKIM selectors it publishes.
    'services' => [
        'ictwebsolution' => ['name' => 'ICTWebSolution', 'initials' => 'IWS', 'color' => '#4f46e5', 'kind' => 'mail', 'include' => null, 'selectors' => []],
        'm365' => ['name' => 'Microsoft 365', 'initials' => 'M365', 'color' => '#0078d4', 'kind' => 'mail', 'include' => 'spf.protection.outlook.com', 'selectors' => ['selector1', 'selector2']],
        'google' => ['name' => 'Google Workspace', 'initials' => 'G', 'color' => '#4285f4', 'kind' => 'mail', 'include' => '_spf.google.com', 'selectors' => ['google']],
        'transip' => ['name' => 'TransIP', 'initials' => 'T', 'color' => '#0a5ad4', 'kind' => 'mail', 'include' => '_spf.transip.email', 'selectors' => ['transip-a', 'transip-b', 'transip-c']],
        'proofpoint' => ['name' => 'Proofpoint', 'initials' => 'PP', 'color' => '#e0701b', 'kind' => 'mail', 'include' => null, 'selectors' => []],
        'mimecast' => ['name' => 'Mimecast', 'initials' => 'MC', 'color' => '#e84a2d', 'kind' => 'mail', 'include' => null, 'selectors' => []],
        'spamexperts' => ['name' => 'SpamExperts', 'initials' => 'SE', 'color' => '#2b8a3e', 'kind' => 'mail', 'include' => null, 'selectors' => []],
        'proton' => ['name' => 'Proton Mail', 'initials' => 'P', 'color' => '#6d4aff', 'kind' => 'mail', 'include' => '_spf.protonmail.ch', 'selectors' => ['protonmail', 'protonmail2', 'protonmail3']],
        'zoho' => ['name' => 'Zoho Mail', 'initials' => 'Z', 'color' => '#d9342b', 'kind' => 'mail', 'include' => 'zoho.eu', 'selectors' => ['zoho', 'zmail']],
        'siteground' => ['name' => 'SiteGround', 'initials' => 'SG', 'color' => '#7d3cb5', 'kind' => 'mail', 'include' => null, 'selectors' => ['default']],
        'fastmail' => ['name' => 'Fastmail', 'initials' => 'FM', 'color' => '#0067b9', 'kind' => 'mail', 'include' => 'spf.messagingengine.com', 'selectors' => ['fm1', 'fm2', 'fm3']],
        'mailchimp' => ['name' => 'Mailchimp', 'initials' => 'MC', 'color' => '#d9a400', 'kind' => 'sender', 'include' => 'servers.mcsv.net', 'selectors' => ['k1', 'k2', 'k3', 'mandrill']],
        'sendgrid' => ['name' => 'SendGrid', 'initials' => 'SG', 'color' => '#1a82e2', 'kind' => 'sender', 'include' => 'sendgrid.net', 'selectors' => ['s1', 's2']],
        'mailgun' => ['name' => 'Mailgun', 'initials' => 'MG', 'color' => '#e5322d', 'kind' => 'sender', 'include' => 'mailgun.org', 'selectors' => ['smtp', 'mailo', 'k1']],
        'ses' => ['name' => 'Amazon SES', 'initials' => 'SES', 'color' => '#ff9900', 'kind' => 'sender', 'include' => 'amazonses.com', 'selectors' => []],
        'flowmailer' => ['name' => 'Flowmailer', 'initials' => 'FM', 'color' => '#00a1a1', 'kind' => 'sender', 'include' => 'spf.flowmailer.net', 'selectors' => []],
        'mailjet' => ['name' => 'Mailjet', 'initials' => 'MJ', 'color' => '#ff8a1f', 'kind' => 'sender', 'include' => 'spf.mailjet.com', 'selectors' => ['mailjet']],
        'salesforce' => ['name' => 'Salesforce', 'initials' => 'SF', 'color' => '#00a1e0', 'kind' => 'sender', 'include' => '_spf.salesforce.com', 'selectors' => []],
        'brevo' => ['name' => 'Brevo', 'initials' => 'B', 'color' => '#0b996e', 'kind' => 'sender', 'include' => 'spf.brevo.com', 'selectors' => ['mail', 'brevo1', 'brevo2']],
        'mailerlite' => ['name' => 'MailerLite', 'initials' => 'ML', 'color' => '#09c269', 'kind' => 'sender', 'include' => '_spf.mlsend.com', 'selectors' => ['ml', 'litesrv']],
        'exact' => ['name' => 'Exact', 'initials' => 'EX', 'color' => '#e30613', 'kind' => 'sender', 'include' => '_spf.exact.com', 'selectors' => []],
    ],

    // MX host pattern => service key.
    'mx_providers' => [
        '*.mail.protection.outlook.com' => 'm365',
        '*.mx.microsoft' => 'm365',
        'aspmx.l.google.com' => 'google',
        '*.aspmx.l.google.com' => 'google',
        '*.googlemail.com' => 'google',
        'smtp.google.com' => 'google',
        '*.transip.email' => 'transip',
        '*.antispamcloud.com' => 'spamexperts',
        '*.spamexperts.*' => 'spamexperts',
        '*.mimecast.com' => 'mimecast',
        '*.pphosted.com' => 'proofpoint',
        '*.ppe-hosted.com' => 'proofpoint',
        '*.protonmail.ch' => 'proton',
        '*.zoho.eu' => 'zoho',
        '*.zoho.com' => 'zoho',
        'mx*.mailspamprotection.com' => 'siteground',
        '*.messagingengine.com' => 'fastmail',
    ],

    // SPF include target pattern => service key. Nested includes inherit the key of their parent.
    'spf_includes' => [
        // ICTWebSolution's own mail platform.
        'spf.mydomainprovider.com' => 'ictwebsolution',
        '_spf.mijnspamfilter.nl' => 'ictwebsolution',
        '_servers.webhostingcontroller.com' => 'ictwebsolution',
        'spf.protection.outlook.com' => 'm365',
        '_spf.google.com' => 'google',
        'servers.mcsv.net' => 'mailchimp',
        'spf.mandrillapp.com' => 'mailchimp',
        'sendgrid.net' => 'sendgrid',
        'mailgun.org' => 'mailgun',
        '*.mailgun.org' => 'mailgun',
        'amazonses.com' => 'ses',
        '*.amazonses.com' => 'ses',
        'spf.flowmailer.net' => 'flowmailer',
        '_spf.exact.com' => 'exact',
        'spf.mailjet.com' => 'mailjet',
        '_spf.salesforce.com' => 'salesforce',
        'spf.brevo.com' => 'brevo',
        'spf.sendinblue.com' => 'brevo',
        '_spf.transip.email' => 'transip',
        '_spf.protonmail.ch' => 'proton',
        'zoho.eu' => 'zoho',
        'zoho.com' => 'zoho',
        'one.zoho.eu' => 'zoho',
        '*._netblocks.mimecast.com' => 'mimecast',
        '*.pphosted.com' => 'proofpoint',
        '*.antispamcloud.com' => 'spamexperts',
        'spf.messagingengine.com' => 'fastmail',
        '_spf.mlsend.com' => 'mailerlite',
        'mlsend.com' => 'mailerlite',
    ],

    // DKIM CNAME target pattern => service key: a selector that points here shows the service signs for the domain.
    'dkim_targets' => [
        '*.onmicrosoft.com' => 'm365',
        '*.dkim.mail.microsoft' => 'm365',
        '*.mcsv.net' => 'mailchimp',
        '*.mandrillapp.com' => 'mailchimp',
        '*.sendgrid.net' => 'sendgrid',
        '*.mailgun.org' => 'mailgun',
        '*.amazonses.com' => 'ses',
        '*.mlsend.com' => 'mailerlite',
        '*.transip.email' => 'transip',
        '*.protonmail.ch' => 'proton',
        '*.messagingengine.com' => 'fastmail',
    ],

    // Nameserver host pattern => DNS provider, drawn like the services.
    'dns_providers' => [
        '*.ns.cloudflare.com' => ['key' => 'cloudflare', 'name' => 'Cloudflare', 'initials' => 'CF', 'color' => '#f38020'],
        'ns*.transip.*' => ['key' => 'transip', 'name' => 'TransIP', 'initials' => 'T', 'color' => '#0a5ad4'],
        'ns*.antagonist.*' => ['key' => 'antagonist', 'name' => 'Antagonist', 'initials' => 'AN', 'color' => '#1b4f8f'],
        '*.hostnet.nl' => ['key' => 'hostnet', 'name' => 'Hostnet', 'initials' => 'H', 'color' => '#00a3e0'],
        '*.versio.*' => ['key' => 'versio', 'name' => 'Versio', 'initials' => 'V', 'color' => '#e4002b'],
        '*.mijndomein.nl' => ['key' => 'mijndomein', 'name' => 'Mijndomein', 'initials' => 'MD', 'color' => '#ff6600'],
        '*.openprovider.*' => ['key' => 'openprovider', 'name' => 'Openprovider', 'initials' => 'OP', 'color' => '#1f4b8f'],
        'ns-*.awsdns-*' => ['key' => 'route53', 'name' => 'AWS Route 53', 'initials' => 'R53', 'color' => '#8c4fff'],
        '*.azure-dns.*' => ['key' => 'azure', 'name' => 'Azure DNS', 'initials' => 'AZ', 'color' => '#0078d4'],
        'ns-cloud-*.googledomains.com' => ['key' => 'gcloud', 'name' => 'Google Cloud DNS', 'initials' => 'GC', 'color' => '#4285f4'],
        '*.domaincontrol.com' => ['key' => 'godaddy', 'name' => 'GoDaddy', 'initials' => 'GD', 'color' => '#1bdbdb'],
        '*.hetzner.com' => ['key' => 'hetzner', 'name' => 'Hetzner', 'initials' => 'HZ', 'color' => '#d50c2d'],
        '*.hetzner.de' => ['key' => 'hetzner', 'name' => 'Hetzner', 'initials' => 'HZ', 'color' => '#d50c2d'],
        '*.second-ns.com' => ['key' => 'hetzner', 'name' => 'Hetzner', 'initials' => 'HZ', 'color' => '#d50c2d'],
        '*.second-ns.de' => ['key' => 'hetzner', 'name' => 'Hetzner', 'initials' => 'HZ', 'color' => '#d50c2d'],
        '*.strato.de' => ['key' => 'strato', 'name' => 'Strato', 'initials' => 'S', 'color' => '#f58220'],
        '*.rzone.de' => ['key' => 'strato', 'name' => 'Strato', 'initials' => 'S', 'color' => '#f58220'],
        '*.stratoserver.net' => ['key' => 'strato', 'name' => 'Strato', 'initials' => 'S', 'color' => '#f58220'],
        '*.one.com' => ['key' => 'onecom', 'name' => 'one.com', 'initials' => '1', 'color' => '#76b82a'],
        '*.vimexx.nl' => ['key' => 'vimexx', 'name' => 'Vimexx', 'initials' => 'VX', 'color' => '#00a0e3'],
    ],

    // Score weights (spec 4). MX and TLS-RPT carry no weight. A parked domain scores only SPF, DMARC and DNSSEC.
    'weights' => ['dmarc' => 35, 'spf' => 25, 'dkim' => 25, 'mta_sts' => 7, 'dnssec' => 5, 'bimi' => 3],

    // Seconds the registrar lookup (RDAP) may take before the scan goes on without it.
    'registrar_timeout' => 2,

    // Selectors tried on every scan (spec 2.3), after the ones the MX and SPF services point to.
    'dkim_selectors' => [
        'selector1', 'selector2', 'google', 'k1', 'k2', 'k3', 's1', 's2', 'default', 'dkim', 'mail', 'smtp',
        'mxvault', 'transip-a', 'transip-b', 'transip-c', 'fm1', 'fm2', 'fm3', 'protonmail', 'protonmail2',
        'protonmail3', 'zoho', 'zmail', 'mandrill', 'everlytickey1', 'everlytickey2', 'cm', 'sig1',
    ],

    // Extra selectors a visitor may add per scan.
    'max_custom_selectors' => 5,
];

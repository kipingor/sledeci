<?php

/**
 * Fields the onboarding interview can fill. Keys match BusinessProfile columns.
 * Which of them are REQUIRED comes from BusinessProfile::REQUIRED_FOR_ONBOARDING,
 * so there is a single source of truth.
 *
 * type: text | list | number | currency | bool
 */
return [

    'fields' => [
        'business_name' => ['label' => 'Business name', 'type' => 'text', 'max' => 255, 'hint' => 'The trading name.'],
        'description' => ['label' => 'What the business does', 'type' => 'text', 'hint' => 'In the owner\'s own words.'],
        'services' => ['label' => 'Services offered', 'type' => 'list', 'hint' => 'Each specific service as its own item.'],
        'differentiators' => ['label' => 'Why clients choose them', 'type' => 'text', 'hint' => 'What sets them apart from competitors.'],
        'ideal_client' => ['label' => 'Ideal client', 'type' => 'text', 'hint' => 'Size, type of organisation, the problem they have.'],
        'target_industries' => ['label' => 'Industries to target', 'type' => 'list', 'hint' => 'One industry per item.'],
        'target_regions' => ['label' => 'Target regions', 'type' => 'list', 'hint' => 'Countries, cities or areas, including local towns if local businesses should be found.'],
        'buying_signals' => ['label' => 'Signs a business needs these services', 'type' => 'text', 'hint' => 'For example: outdated website, manual spreadsheets.'],
        'pricing_currency' => ['label' => 'Pricing currency', 'type' => 'currency', 'hint' => 'Three-letter code such as KES or USD.'],
        'pricing_min' => ['label' => 'Smallest project taken on', 'type' => 'number', 'hint' => 'A number, in the pricing currency.'],
        'pricing_max' => ['label' => 'Largest project taken on', 'type' => 'number', 'hint' => 'A number, in the pricing currency.'],
        'typical_project_size' => ['label' => 'Typical project', 'type' => 'text', 'hint' => 'What a usual project looks like.'],
        'tone_of_voice' => ['label' => 'Tone of voice', 'type' => 'text', 'hint' => 'How emails should sound.'],
        'email_signature' => ['label' => 'Email signature', 'type' => 'text', 'max' => 1000, 'hint' => 'Name, title, company and contact details.'],
        'sending_domain' => ['label' => 'Sending email domain', 'type' => 'text', 'max' => 255, 'hint' => 'The domain outreach is sent from.'],
        'do_not_contact' => ['label' => 'Do-not-contact list', 'type' => 'list', 'hint' => 'Emails, domains or companies never to contact.'],
        'competitors' => ['label' => 'Competitors', 'type' => 'list', 'hint' => 'Agents avoid these as leads.'],
        'tenders_enabled' => ['label' => 'Tender agent on or off', 'type' => 'bool', 'hint' => 'Whether to look for tenders, RFPs and RFQs.'],
        'tender_sources' => ['label' => 'Tender sources', 'type' => 'list', 'hint' => 'Portals or web addresses to watch.'],
        'certifications' => ['label' => 'Certifications and registrations', 'type' => 'list', 'hint' => 'Licences, tax and procurement registrations.'],
        'tender_min_value' => ['label' => 'Smallest tender worth bidding on', 'type' => 'number', 'hint' => 'A number.'],
        'tender_max_value' => ['label' => 'Largest tender deliverable', 'type' => 'number', 'hint' => 'A number.'],
        'bid_notes' => ['label' => 'Other bidding notes', 'type' => 'text', 'hint' => 'Anything else agents should know about bidding.'],
    ],

    // Default max characters for a text answer.
    'max_text_length' => 3000,

    // How many past chat turns are stored in the session and sent to the model.
    'max_history_turns' => 40,
];

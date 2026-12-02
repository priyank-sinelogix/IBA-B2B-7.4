<?php

return [

    'currency' => 'USD',

    // Longest weight a customer may type in (grams). Anything above the chart's own limit
    // still just says "contact our team"; this only guards against nonsense input.
    'max_input_weight_g' => 1000000,

    // The important-information points shown on the customer page, the admin preview and
    // the first page of the PDF. Static on purpose (agreed with the client) — change the
    // wording here and it updates everywhere.
    'notes' => [
        'DHL E-commerce: All rates are DDP (Delivered Duty Paid), with applicable customs duties and taxes included.',
        'All Other Shipping Services: Rates do not include customs duties, tariffs, VAT/GST or other applicable destination-country taxes. These vary depending on the country and its regulations. Customers can contact our team for further clarification.',
        'All shipping rates are in USD.',
        'Shipping charges are calculated based on chargeable weight, which may include actual or volumetric weight, as applicable.',
        'Rates are subject to revision in case of significant fluctuations in USD–INR exchange rates, carrier price revisions, fuel surcharges or other shipping-related changes.',
        'Shipping timelines are indicative and subject to carrier operations, customs clearance and destination-specific conditions.',
        'Rates are applicable up to the weight limits specified in the chart. For higher weights or special shipments, customers should contact our team.',
        'Final shipping charges will be confirmed based on the applicable rates at dispatch.',
    ],

    'disclaimer' => 'All rates in this chart are subject to revision. Rates are in USD and exclude customs duties and taxes unless the service is marked DDP. Final shipping charges will be confirmed based on the applicable rates at dispatch.',
];

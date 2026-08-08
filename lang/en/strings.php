<?php

return [
    'title' => 'Secret Variables',

    'section_managed' => 'Managed variables',
    'section_managed_help' => 'Values for these are stored encrypted here instead of in the server\'s variables, and cannot be read back from the panel. Unticking one does not restore its stored values — servers using it get an empty value until it is managed again.',
    'stored_on' => 'in use on :count server(s)',
    'suggested' => 'usually a credential',

    'field_set' => 'Set — type to replace',
    'field_empty' => 'Not set',
    'field_help' => 'Stored encrypted. It cannot be shown again once saved.',
];

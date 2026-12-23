'use strict';

// Suggests the time zone this device uses. Nothing is saved until a person confirms it.
{
    const select = document.getElementById('time-zone');
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    // Some devices use an older name that isn't in the list. Then the person chooses without a suggestion.
    if (select.value === '' && [...select.options].some((option) => option.value === zone)) {
        select.value = zone;
        document.getElementById('time-zone-suggestion').hidden = false;
    }
}

<?php

namespace Sunlit\Foundation\Extensions;

enum SettingType: string
{
    case Boolean = 'boolean';
    case Text = 'text';
    case Integer = 'integer';
    case Select = 'select';

    /** A list of the tenant's members, stored as user ids. */
    case Members = 'members';
}

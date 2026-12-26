<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

enum AF_ACS_EventAudience: string
{
    case Public = 'public';
    case Personal = 'personal';
    case Group = 'group';
    case Gm = 'gm_only';
    case Internal = 'internal';
}

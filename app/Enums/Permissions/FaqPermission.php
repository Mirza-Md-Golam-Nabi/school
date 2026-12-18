<?php

namespace App\Enums\Permissions;

/**
 * Admin and super-admin always see the FAQ; any other role (teacher, staff)
 * sees it only when given this permission.
 */
enum FaqPermission: string
{
    case VIEW_FAQS = 'view_faqs';
}

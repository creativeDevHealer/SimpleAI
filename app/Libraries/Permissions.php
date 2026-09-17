<?php

namespace App\Libraries;

/**
 * Permissions
 *
 * Source of truth for the organization-level granular permission system.
 * Permissions are grouped into named roles (organization_roles table). The
 * organization Owner always has every permission regardless of role.
 */
class Permissions
{
    // Report actions
    public const CREATE_REPORTS    = 'create_reports';
    public const EDIT_REPORTS      = 'edit_reports';
    public const DUPLICATE_REPORTS = 'duplicate_reports';
    public const SEND_REPORTS      = 'send_reports';   // "share reports" in the UI
    public const DELETE_REPORTS    = 'delete_reports';

    // Visibility
    public const VIEW_ALL_REPORTS = 'view_all_reports';
    public const VIEW_ALL_ISSUES  = 'view_all_issues';

    // Viewing
    public const VIEW_PROFILE      = 'view_profile';      // access and edit org profile (logo/header/phones)
    public const VIEW_SUBSCRIPTION = 'view_subscription'; // view subscription plan & details

    // Organization administration
    public const CONTROL_HEADER    = 'control_header';   // legacy profile access + report settings
    public const MANAGE_EMPLOYEES  = 'manage_employees';
    public const MANAGE_ROLES      = 'manage_roles';     // owner-only — never grantable to a custom role
    public const MANAGE_FOLDERS    = 'manage_folders';
    public const ASSIGN_FOLDERS    = 'assign_folders';

    // Price quotes — the "manager permission" of simpleai.pdf: finalize a quote
    // with unpriced items, override measured quantities, change locked units and
    // edit the organization's price list.
    public const APPROVE_QUOTES    = 'approve_quotes';

    /**
     * Every valid permission key, including owner-only ones. Used only for the
     * organization Owner short-circuit (the Owner implicitly holds all of these).
     *
     * @return string[]
     */
    public static function all(): array
    {
        return [
            self::CREATE_REPORTS,
            self::EDIT_REPORTS,
            self::DUPLICATE_REPORTS,
            self::SEND_REPORTS,
            self::DELETE_REPORTS,
            self::VIEW_ALL_REPORTS,
            self::VIEW_ALL_ISSUES,
            self::VIEW_PROFILE,
            self::VIEW_SUBSCRIPTION,
            self::CONTROL_HEADER,
            self::MANAGE_EMPLOYEES,
            self::MANAGE_ROLES,
            self::MANAGE_FOLDERS,
            self::ASSIGN_FOLDERS,
            self::APPROVE_QUOTES,
        ];
    }

    /**
     * Permissions that can be granted to a custom role (the permission catalog
     * shown in the UI). Excludes owner-only permissions such as `manage_roles`,
     * which stay reserved for the organization Owner.
     *
     * @return string[]
     */
    public static function assignable(): array
    {
        return array_values(array_diff(self::all(), [self::MANAGE_ROLES]));
    }

    /**
     * Permission sets for the 3 system-default roles, keyed by slug.
     *
     * @return array<string, string[]>
     */
    public static function systemRolePresets(): array
    {
        return [
            'org_manager'     => self::all(),
            'project_manager' => [
                self::CREATE_REPORTS,
                self::EDIT_REPORTS,
                self::DUPLICATE_REPORTS,
                self::SEND_REPORTS,
                self::DELETE_REPORTS,
                self::VIEW_ALL_REPORTS,
                self::VIEW_ALL_ISSUES,
                self::VIEW_PROFILE,
                self::VIEW_SUBSCRIPTION,
                self::MANAGE_EMPLOYEES,
                self::MANAGE_FOLDERS,
                self::ASSIGN_FOLDERS,
                self::APPROVE_QUOTES,
            ],
            'employee'        => [
                self::CREATE_REPORTS,
                self::EDIT_REPORTS,
                self::DUPLICATE_REPORTS,
                self::SEND_REPORTS,
                self::VIEW_PROFILE,
                self::ASSIGN_FOLDERS,
            ],
        ];
    }

    /**
     * Filter an arbitrary list down to valid, grantable permission keys.
     * Owner-only permissions (e.g. `manage_roles`) are stripped here so they can
     * only ever be held via the Owner short-circuit, never a stored role.
     *
     * @param  mixed $permissions
     * @return string[]
     */
    public static function sanitize($permissions): array
    {
        if (is_string($permissions)) {
            $decoded    = json_decode($permissions, true);
            $permissions = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($permissions)) {
            return [];
        }

        return array_values(array_intersect(self::assignable(), array_unique($permissions)));
    }
}

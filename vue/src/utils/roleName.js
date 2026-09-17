// Built-in organization roles are stored with Hebrew names (see the
// SeedAndBackfillOrganizationRoles migration). Show them in the app's language
// unless the organization gave the role its own name.
const DEFAULT_NAMES = {
  org_manager: "מנהל ארגון",
  project_manager: "מנהל פרויקט",
  employee: "עובד",
};

export function roleDisplayName(role, t) {
  if (!role) return "";
  const defaultName = DEFAULT_NAMES[role.slug];
  if (defaultName && (!role.name || role.name === defaultName || Number(role.is_system_default) === 1)) {
    return t(`organization.hub.systemRoles.${role.slug}`);
  }
  return role.name || "";
}

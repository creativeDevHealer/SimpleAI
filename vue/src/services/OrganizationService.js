import { t } from '@/plugins/i18n'
import { fetchApi } from "@/plugins/axios";
import api from "@/plugins/axios";

/**
 * Organization Service
 *
 * API wrapper for employee management, roles, and the organization profile.
 * All calls return the standard { status, data, message } envelope.
 */

// ---------------------------------------------------------------------------
// Members / employees
// ---------------------------------------------------------------------------

export function getMembers() {
  return fetchApi("api/organization/members");
}

export function inviteMember(email, organizationRoleId) {
  return fetchApi("api/organization/members/invite", {
    method: "POST",
    data: { email, organization_role_id: organizationRoleId },
  });
}

export function createMember(payload) {
  // payload: { email, password, first_name, last_name, organization_role_id }
  return fetchApi("api/organization/members/create", {
    method: "POST",
    data: payload,
  });
}

export function updateMemberRole(memberId, organizationRoleId) {
  return fetchApi(`api/organization/members/${memberId}/role`, {
    method: "PUT",
    data: { organization_role_id: organizationRoleId },
  });
}

export function removeMember(memberId) {
  return fetchApi(`api/organization/members/${memberId}`, {
    method: "DELETE",
  });
}

export function resendInvitation(inviteId) {
  return fetchApi(`api/organization/members/invitations/${inviteId}/resend`, {
    method: "POST",
  });
}

export function revokeInvitation(inviteId) {
  return fetchApi(`api/organization/members/invitations/${inviteId}`, {
    method: "DELETE",
  });
}

// ---------------------------------------------------------------------------
// Roles
// ---------------------------------------------------------------------------

export function getRoles() {
  return fetchApi("api/organization/roles");
}

export function createRole(name, permissions) {
  return fetchApi("api/organization/roles", {
    method: "POST",
    data: { name, permissions },
  });
}

export function updateRole(roleId, payload) {
  // payload: { name?, permissions? }
  return fetchApi(`api/organization/roles/${roleId}`, {
    method: "PUT",
    data: payload,
  });
}

export function deleteRole(roleId) {
  return fetchApi(`api/organization/roles/${roleId}`, {
    method: "DELETE",
  });
}

// ---------------------------------------------------------------------------
// Organization profile (header / branding)
// ---------------------------------------------------------------------------

export function getOrganizationProfile() {
  return fetchApi("api/organization/profile");
}

export async function updateOrganizationProfile(formData) {
  // formData: FormData (supports optional logo file)
  try {
    const response = await api.post("api/organization/profile", formData);
    return response.data;
  } catch (err) {
    if (err.response && err.response.data) {
      return err.response.data;
    }
    return { status: false, message: err.message || t('common.networkError'), data: null };
  }
}

// ---------------------------------------------------------------------------
// Invitations (public accept flow)
// ---------------------------------------------------------------------------

export function getInvitation(token) {
  return fetchApi(`api/invitations/${token}`);
}

export function acceptInvitation(token, payload) {
  // payload: { password, first_name, last_name }
  return fetchApi(`api/invitations/${token}/accept`, {
    method: "POST",
    data: payload,
  });
}

/**
 * Accept an invitation as an already-authenticated user.
 * Moves the current user into the invited organisation and returns new tokens.
 */
export function acceptInvitationAsExisting(token) {
  return fetchApi(`api/organization/join/${token}`, {
    method: "POST",
  });
}

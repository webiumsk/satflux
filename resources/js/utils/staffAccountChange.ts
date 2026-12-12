/** Roles that can read other merchants' data or manage accounts. */
const STAFF_ROLES = ["support", "admin"];

export interface AdminEditableUser {
  email: string;
  role: string;
}

/**
 * Mirrors AdminController::update: granting a staff role, or changing the
 * role or email of an account that already holds one, needs a second
 * confirmation from the acting admin (password, or an emailed code for
 * accounts without one).
 */
export function isStaffAccountChange(
  original: AdminEditableUser,
  next: AdminEditableUser,
): boolean {
  const oldRole = original.role || "free";
  const newRole = next.role || "free";
  const roleChanged = oldRole !== newRole;
  const emailChanged = original.email !== next.email;

  return (
    (roleChanged && STAFF_ROLES.includes(newRole)) ||
    ((roleChanged || emailChanged) && STAFF_ROLES.includes(oldRole))
  );
}

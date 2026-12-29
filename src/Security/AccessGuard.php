<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Security;

use Catlyn\DataImportBundle\Template\Template;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Catlyn\Tool\Authentication;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Who may do what:
 *  - "catlyn_data_import" (manage): create, change and delete templates, run every template;
 *  - "catlyn_data_import_run" (run): see templates and run them; a template can restrict running to some users or roles.
 */
class AccessGuard
{
    public const PERMISSION_MANAGE = 'catlyn_data_import';
    public const PERMISSION_RUN = 'catlyn_data_import_run';

    public function __construct(private readonly ?Security $security = null)
    {
    }

    public function user(?Request $request = null): ?User
    {
        $user = $this->security?->getUser();
        if ($user instanceof SecurityUser) {
            return $user->getUser();
        }

        return $request ? Authentication::authenticateSession($request) : null;
    }

    public static function canManage(?User $user): bool
    {
        return $user !== null && ($user->isAdmin() || $user->isAllowed(self::PERMISSION_MANAGE));
    }

    public static function canView(?User $user): bool
    {
        return self::canManage($user) || ($user !== null && $user->isAllowed(self::PERMISSION_RUN));
    }

    public static function canRun(?User $user, Template $template): bool
    {
        if (self::canManage($user)) {
            return true;
        }
        if ($user === null || !$user->isAllowed(self::PERMISSION_RUN)) {
            return false;
        }
        $allowed = $template->permissions();
        if ($allowed['users'] === [] && $allowed['roles'] === []) {
            return true;
        }
        if (\in_array($user->getName(), $allowed['users'], true) || \in_array((string) $user->getId(), $allowed['users'], true)) {
            return true;
        }
        foreach ($user->getRoles() as $roleId) {
            $role = User\Role::getById((int) $roleId);
            if ($role && (\in_array($role->getName(), $allowed['roles'], true) || \in_array((string) $roleId, $allowed['roles'], true))) {
                return true;
            }
        }

        return false;
    }

    public function requireView(Request $request): User
    {
        $user = $this->user($request);
        if (!self::canView($user)) {
            throw new AccessDeniedHttpException('You need the "Data Import" permission to open this page.');
        }

        return $user;
    }

    public function requireManage(Request $request): User
    {
        $user = $this->user($request);
        if (!self::canManage($user)) {
            throw new AccessDeniedHttpException('Only users with the "Data Import: manage templates" permission can change templates.');
        }

        return $user;
    }

    public function requireRun(Request $request, Template $template): User
    {
        $user = $this->user($request);
        if (!self::canRun($user, $template)) {
            throw new AccessDeniedHttpException(\sprintf('You may not run the template "%s".', $template->name));
        }

        return $user;
    }
}

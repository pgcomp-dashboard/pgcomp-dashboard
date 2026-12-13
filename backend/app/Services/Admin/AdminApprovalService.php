<?php

namespace App\Services\Admin;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class AdminApprovalService
{
    public function listPending(): Collection
    {
        return User::anyAdminRequest()
            ->onlyPendingAdminRequest()
            ->latest()
            ->get();
    }

    public function listAll(): Collection
    {
        return User::anyAdminRequest()
            ->latest()
            ->get();
    }

    public function approveOrReject(User $user, string $status, int $reviewerId): array
    {
        $isAdmin = $status === User::STATUS_APPROVED;

        $user->admin_status = $status;
        $user->is_admin = $isAdmin;
        $user->approved_by_id = $isAdmin ? $reviewerId : null;

        if ($user->type === UserType::ADMIN) {
            $user->is_approved = $isAdmin;
        }

        $user->save();

        return [
            'message' => $isAdmin ? 'Usuário aprovado!' : 'Usuário rejeitado!',
            'user' => $user,
        ];
    }
}

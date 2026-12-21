<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        $users = User::query()
            ->orderByDesc('is_admin')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_admin' => $user->is_admin,
                'is_active' => $user->is_active,
                'last_login_at' => $user->last_login_at
                    ?->timezone('America/Mexico_City')
                    ->format('d/m/Y H:i'),
            ]);

        return Inertia::render('users/Index', [
            'users' => $users,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('users/Create');
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        User::query()->create([
            ...$request->safe()->only(['name', 'email', 'password']),
            'is_admin' => false,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Usuario creado.',
        ]);

        return to_route('users.index');
    }

    public function edit(User $user): Response
    {
        return Inertia::render('users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_admin' => $user->is_admin,
            ],
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->safe()->only(['name', 'email']);

        if (filled($request->validated('password'))) {
            $data['password'] = $request->validated('password');
        }

        $user->update($data);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Usuario actualizado.',
        ]);

        return to_route('users.index');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $actor = $request->user();

        if ($actor !== null && $actor->is($user)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'No puedes desactivar tu propia cuenta.',
            ]);

            return back();
        }

        if ($user->isAdmin()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'No se puede desactivar a un administrador.',
            ]);

            return back();
        }

        $user->update([
            'is_active' => $validated['is_active'],
        ]);

        if (! $user->is_active) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $user->is_active ? 'Usuario activado.' : 'Usuario desactivado.',
        ]);

        return back();
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminUserController extends Controller
{
    public function index()
    {
        $users = User::orderBy('name')->paginate(25);

        return view('admin.users.index', compact('users'));
    }

    public function create()
    {
        return view('admin.users.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in(User::ROLES)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);

        $user = User::create($data);
        AuditLogger::log('admin.created', $user, 'Created admin '.$user->email);

        return redirect()->route('admin.users.index')->with('success', 'Administrator created.');
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(User::ROLES)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => ['nullable', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);

        if ($request->user()->is($user) && ($data['role'] !== User::ROLE_SUPER_ADMIN || $data['status'] !== 'active')) {
            return back()->withErrors(['role' => 'You cannot demote or deactivate your own account.']);
        }

        if ($user->role === User::ROLE_SUPER_ADMIN && $data['role'] !== User::ROLE_SUPER_ADMIN
            && User::where('role', User::ROLE_SUPER_ADMIN)->where('status', 'active')->count() <= 1) {
            return back()->withErrors(['role' => 'At least one active super admin is required.']);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);
        AuditLogger::log('admin.updated', $user, 'Updated admin '.$user->email);

        return redirect()->route('admin.users.index')->with('success', 'Administrator updated.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($request->user()->is($user)) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->role === User::ROLE_SUPER_ADMIN && User::where('role', User::ROLE_SUPER_ADMIN)->count() <= 1) {
            return back()->with('error', 'The last super admin cannot be deleted.');
        }

        AuditLogger::log('admin.deleted', $user, 'Deleted admin '.$user->email);
        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'Administrator deleted.');
    }
}

<x-admin-layout header="Platform users">
<div class="gdh-admin space-y-6" x-data="{ showNewModal: false, editUser: null }">
    <style>
        .gdh-admin {
            --ad-surface: #ffffff;
            --ad-muted: #596371;
            --ad-text: #18181b;
            --ad-line: #e4e4e7;
            --ad-hover: #f7f8fa;
        }
        .dark .gdh-admin {
            --ad-surface: #151618;
            --ad-muted: #b2b8c1;
            --ad-text: #f1f3f5;
            --ad-line: #34373c;
            --ad-hover: #1c1e21;
        }
        .gdh-admin .ad-panel {
            background: var(--ad-surface);
            border: 1px solid var(--ad-line);
            border-radius: 14px;
        }
        .gdh-admin .ad-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: var(--ad-text); color: var(--ad-surface);
            border: 1px solid var(--ad-text); border-radius: 10px;
            padding: 8px 14px; font-size: 13px; font-weight: 600;
            transition: opacity 0.15s ease;
        }
        .gdh-admin .ad-primary:hover { opacity: 0.88; }
        .gdh-admin .ad-secondary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: transparent; color: var(--ad-text);
            border: 1px solid var(--ad-line); border-radius: 10px;
            padding: 7px 12px; font-size: 12px; font-weight: 500;
            transition: background-color 0.15s ease;
        }
        .gdh-admin .ad-secondary:hover { background: var(--ad-hover); }
        .gdh-admin .ad-danger-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: transparent; color: #dc2626;
            border: 1px solid rgba(220, 38, 38, 0.3); border-radius: 10px;
            padding: 7px 11px; font-size: 12px; font-weight: 500;
            transition: background-color 0.15s ease;
        }
        .dark .gdh-admin .ad-danger-btn { color: #f87171; border-color: rgba(248, 113, 113, 0.3); }
        .gdh-admin .ad-danger-btn:hover { background: rgba(220, 38, 38, 0.08); }
        .gdh-admin .ad-pill {
            display: inline-flex; align-items: center; gap: 5px;
            border: 1px solid var(--ad-line); border-radius: 999px;
            padding: 2px 9px; font-size: 11px; font-weight: 500; color: var(--ad-muted);
            text-transform: uppercase; letter-spacing: 0.03em;
        }
        .gdh-admin .ad-status {
            display: inline-flex; align-items: center; gap: 5px;
            border-radius: 999px; padding: 2px 9px; font-size: 11px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.03em;
        }
        .gdh-admin .ad-status.is-good { background: rgba(16, 185, 129, 0.12); color: #047857; }
        .dark .gdh-admin .ad-status.is-good { color: #34d399; }
        .gdh-admin .ad-status.is-bad { background: rgba(239, 68, 68, 0.12); color: #b91c1c; }
        .dark .gdh-admin .ad-status.is-bad { color: #f87171; }
        .gdh-admin .ad-th {
            padding: 12px 16px; text-align: left; font-size: 11px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.06em; color: var(--ad-muted);
        }
        .gdh-admin .ad-td { padding: 14px 16px; vertical-align: middle; }
        .gdh-admin .ad-row:hover { background: var(--ad-hover); }
        .gdh-admin .ad-input {
            width: 100%; background: var(--ad-surface); color: var(--ad-text);
            border: 1px solid var(--ad-line); border-radius: 10px;
            padding: 8px 12px; font-size: 13px; outline: none;
        }
        .gdh-admin .ad-input:focus { border-color: var(--ad-text); }
        .gdh-admin .ad-label {
            display: block; font-size: 12px; font-weight: 500;
            color: var(--ad-muted); margin-bottom: 5px;
        }
        .gdh-admin .ad-dialog {
            background: var(--ad-surface); border: 1px solid var(--ad-line);
            border-radius: 16px; box-shadow: 0 24px 60px rgba(0, 0, 0, 0.25);
        }
    </style>

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight" style="color: var(--ad-text);">{{ __('Platform Users & Roles') }}</h1>
            <p class="text-sm mt-0.5" style="color: var(--ad-muted);">{{ __('Manage super admins, gym owners, trainers, and staff accounts across all tenants.') }}</p>
        </div>
        <button type="button" @click="showNewModal = true" class="ad-primary self-start sm:self-auto">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            {{ __('Create User Account') }}
        </button>
    </div>

    <!-- Filter Toolbar -->
    <form action="{{ route('admin.users') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
        <div class="flex-1">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('Search user name, email, phone...') }}" class="ad-input">
        </div>
        <div class="w-full sm:w-48">
            <select name="role" class="ad-input cursor-pointer" onchange="this.form.submit()">
                <option value="" {{ ($selectedRole ?? '') === '' || ($selectedRole ?? '') === 'all' ? 'selected' : '' }}>{{ __('All Roles') }}</option>
                <option value="gym_owner" {{ ($selectedRole ?? '') === 'gym_owner' ? 'selected' : '' }}>Gym Owner</option>
                <option value="super_admin" {{ ($selectedRole ?? '') === 'super_admin' ? 'selected' : '' }}>Super Admin</option>
                <option value="gym_manager" {{ ($selectedRole ?? '') === 'gym_manager' ? 'selected' : '' }}>Gym Manager</option>
                <option value="trainer" {{ ($selectedRole ?? '') === 'trainer' ? 'selected' : '' }}>Trainer</option>
                <option value="receptionist" {{ ($selectedRole ?? '') === 'receptionist' ? 'selected' : '' }}>Receptionist</option>
                <option value="accountant" {{ ($selectedRole ?? '') === 'accountant' ? 'selected' : '' }}>Accountant</option>
                <option value="staff" {{ ($selectedRole ?? '') === 'staff' ? 'selected' : '' }}>Staff</option>
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="ad-secondary">{{ __('Filter') }}</button>
            @if(request('search') || request('role'))
                <a href="{{ route('admin.users') }}" class="ad-secondary">{{ __('Clear') }}</a>
            @endif
        </div>
    </form>

    <!-- Users Table -->
    <div class="ad-panel overflow-hidden">
        <div class="overflow-x-auto ad-scroll" role="region" aria-label="Platform users" tabindex="0" style="--table-min:800px">
            <table class="w-full text-left border-collapse min-w-[700px]">
                <thead>
                    <tr class="border-b" style="border-color: var(--ad-line);">
                        <th scope="col" class="ad-th">{{ __('User') }}</th>
                        <th scope="col" class="ad-th">{{ __('Email') }}</th>
                        <th scope="col" class="ad-th">{{ __('Role') }}</th>
                        <th scope="col" class="ad-th">{{ __('Assigned Gym') }}</th>
                        <th scope="col" class="ad-th">{{ __('Status') }}</th>
                        <th scope="col" class="ad-th text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--ad-line);">
                    @forelse($users as $u)
                        <tr class="ad-row transition-colors">
                            <td class="ad-td">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-full border flex items-center justify-center font-semibold text-xs shrink-0"
                                         style="border-color: var(--ad-line); color: var(--ad-text);">
                                        {{ substr($u->name, 0, 1) }}
                                    </div>
                                    <div>
                                        <div class="text-sm font-medium" style="color: var(--ad-text);">{{ $u->name }}</div>
                                        <div class="text-[11px] font-mono" style="color: var(--ad-muted);">{{ $u->phone ?? __('No phone') }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="ad-td font-mono text-xs" style="color: var(--ad-muted);">{{ $u->email }}</td>
                            <td class="ad-td">
                                <span class="ad-pill">{{ str_replace('_', ' ', $u->role) }}</span>
                            </td>
                            <td class="ad-td text-sm" style="color: var(--ad-text);">
                                {{ $u->tenant->name ?? __('System-Wide') }}
                            </td>
                            <td class="ad-td">
                                <span class="ad-status {{ $u->status === 'ACTIVE' ? 'is-good' : 'is-bad' }}">{{ $u->status }}</span>
                            </td>
                            <td class="ad-td text-right">
                                <div class="inline-flex items-center gap-2">
                                    <button type="button" @click="editUser = {{ json_encode([
                                        'id' => $u->id,
                                        'name' => $u->name,
                                        'email' => $u->email,
                                        'phone' => $u->phone,
                                        'role' => $u->role,
                                        'status' => $u->status,
                                        'tenant_id' => $u->tenant_id,
                                    ]) }}" class="ad-secondary">
                                        {{ __('Edit') }}
                                    </button>

                                    @if($u->id !== auth()->id())
                                        <form action="{{ route('admin.users.delete', $u->id) }}" method="POST"
                                              data-confirm="Are you sure you want to delete user '{{ $u->name }}'? This action cannot be undone."
                                              data-confirm-title="Delete User"
                                              data-confirm-btn="Delete User"
                                              data-confirm-type="danger">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ad-danger-btn">{{ __('Delete') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-10 text-center text-sm" style="color: var(--ad-muted);">{{ __('No users found.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div class="px-5 py-3.5 border-t" style="border-color: var(--ad-line);">
                {{ $users->links() }}
            </div>
        @endif
    </div>

    <!-- Edit User Modal -->
    <div x-show="editUser !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div @click.away="editUser = null" class="ad-dialog w-full max-w-md max-h-[90vh] overflow-y-auto p-6">
            <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                <h3 class="text-base font-semibold" style="color: var(--ad-text);">{{ __('Edit User Account') }}</h3>
                <button type="button" @click="editUser = null" class="p-1 rounded-lg hover:opacity-70" style="color: var(--ad-muted);">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <template x-if="editUser !== null">
                <form :action="'/admin/users/' + editUser.id" method="POST" class="mt-5 space-y-4">
                    @csrf
                    <div>
                        <label class="ad-label">{{ __('Full Name') }} *</label>
                        <input type="text" name="name" x-model="editUser.name" required class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Email') }} *</label>
                        <input type="email" name="email" x-model="editUser.email" required class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Phone') }}</label>
                        <input type="text" name="phone" x-model="editUser.phone" class="ad-input">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="ad-label">{{ __('Role') }}</label>
                            <select name="role" x-model="editUser.role" class="ad-input">
                                <option value="super_admin">Super Admin</option>
                                <option value="gym_owner">Gym Owner</option>
                                <option value="gym_manager">Gym Manager</option>
                                <option value="trainer">Trainer</option>
                                <option value="receptionist">Receptionist</option>
                                <option value="accountant">Accountant</option>
                                <option value="staff">Staff</option>
                            </select>
                        </div>
                        <div>
                            <label class="ad-label">{{ __('Status') }}</label>
                            <select name="status" x-model="editUser.status" class="ad-input">
                                <option value="ACTIVE">ACTIVE</option>
                                <option value="INACTIVE">INACTIVE</option>
                                <option value="SUSPENDED">SUSPENDED</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Assigned Gym Tenant') }}</label>
                        <select name="tenant_id" x-model="editUser.tenant_id" class="ad-input">
                            <option value="">-- No Gym (Global Super Admin) --</option>
                            @foreach($gyms as $g)
                                <option value="{{ $g->id }}">{{ $g->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Reset Password (leave empty to keep current)') }}</label>
                        <input type="password" name="password" placeholder="New password..." class="ad-input">
                    </div>

                    <div class="flex justify-end gap-2.5 pt-4 border-t" style="border-color: var(--ad-line);">
                        <button type="button" @click="editUser = null" class="ad-secondary">{{ __('Cancel') }}</button>
                        <button type="submit" class="ad-primary">{{ __('Update User') }}</button>
                    </div>
                </form>
            </template>
        </div>
    </div>

    <!-- Add User Modal -->
    <div x-show="showNewModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div @click.away="showNewModal = false" class="ad-dialog w-full max-w-md max-h-[90vh] overflow-y-auto p-6">
            <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                <h3 class="text-base font-semibold" style="color: var(--ad-text);">{{ __('Create New User Account') }}</h3>
                <button type="button" @click="showNewModal = false" class="p-1 rounded-lg hover:opacity-70" style="color: var(--ad-muted);">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form action="{{ route('admin.users.store') }}" method="POST" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label class="ad-label">{{ __('Full Name') }} *</label>
                    <input type="text" name="name" required placeholder="Marcus Vance" class="ad-input">
                </div>
                <div>
                    <label class="ad-label">{{ __('Email Address') }} *</label>
                    <input type="email" name="email" required placeholder="user@gym.com" class="ad-input">
                </div>
                <div>
                    <label class="ad-label">{{ __('Phone') }}</label>
                    <input type="text" name="phone" placeholder="+91 98765 43210" class="ad-input">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="ad-label">{{ __('Role') }} *</label>
                        <select name="role" class="ad-input">
                            <option value="super_admin">Super Admin</option>
                            <option value="gym_owner">Gym Owner</option>
                            <option value="gym_manager">Gym Manager</option>
                            <option value="trainer">Trainer</option>
                            <option value="receptionist">Receptionist</option>
                            <option value="accountant">Accountant</option>
                            <option value="staff">Staff</option>
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Status') }}</label>
                        <select name="status" class="ad-input">
                            <option value="ACTIVE">ACTIVE</option>
                            <option value="INACTIVE">INACTIVE</option>
                            <option value="SUSPENDED">SUSPENDED</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="ad-label">{{ __('Gym Tenant') }}</label>
                    <select name="tenant_id" class="ad-input">
                        <option value="">-- None (Super Admin) --</option>
                        @foreach($gyms as $g)
                            <option value="{{ $g->id }}">{{ $g->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="ad-label">{{ __('Initial Password') }} *</label>
                    <input type="password" name="password" required value="password" class="ad-input">
                </div>

                <div class="flex justify-end gap-2.5 pt-4 border-t" style="border-color: var(--ad-line);">
                    <button type="button" @click="showNewModal = false" class="ad-secondary">{{ __('Cancel') }}</button>
                    <button type="submit" class="ad-primary">{{ __('Create Account') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
</x-admin-layout>

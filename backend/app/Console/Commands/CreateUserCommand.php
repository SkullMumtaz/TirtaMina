<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CreateUserCommand extends Command
{
    protected $signature = 'user:create
        {email : Email address for the new user}
        {--name= : Full name (defaults to email local part if omitted)}
        {--role=operator : User role (admin or operator)}
        {--pond=* : Pond ID(s) to assign to the user}';

    protected $description = 'Create a new user account without public registration';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));
        $rawName = trim((string) ($this->option('name') ?? ''));
        $localPart = str_replace('.', ' ', Str::before($email, '@'));
        $name = $rawName !== '' ? $rawName : (Str::headline($localPart) ?: $email);
        $role = trim((string) $this->option('role'));

        $rawPonds = array_values(array_filter(
            (array) $this->option('pond'),
            fn (mixed $value): bool => $value !== null && $value !== '',
        ));
        $ponds = array_map(
            fn (mixed $value): mixed => is_numeric($value) ? (int) $value : $value,
            $rawPonds,
        );

        $password = (string) $this->secret('Masukkan kata sandi (minimal 12 karakter)');

        $validator = Validator::make([
            'email' => $email,
            'name' => $name,
            'role' => $role,
            'password' => $password,
            'ponds' => $ponds,
        ], [
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(['admin', 'operator'])],
            'password' => ['required', 'string', 'min:12'],
            'ponds' => ['array'],
            'ponds.*' => ['integer', 'distinct', 'exists:ponds,id'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($name, $email, $role, $password, $ponds): User {
            $created = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'role' => $role,
            ]);

            if ($ponds !== []) {
                $created->ponds()->sync($ponds);
            }

            return $created;
        });

        $pondSummary = $user->isAdmin()
            ? 'all (admin)'
            : ($ponds !== [] ? implode(', ', $ponds) : 'none');

        $this->info('User created successfully.');
        $this->line("ID: {$user->id}");
        $this->line("Name: {$user->name}");
        $this->line("Email: {$user->email}");
        $this->line("Role: {$user->role}");
        $this->line("Ponds: {$pondSummary}");

        return self::SUCCESS;
    }
}

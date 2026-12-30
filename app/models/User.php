
<?php

class User
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /*
    |--------------------------------------------------------------------------
    | Find User By Email
    |--------------------------------------------------------------------------
    */

    public function findByEmail(string $email): ?array
    {
        $sql = "
            SELECT
                id,
                full_name,
                email,
                password,
                phone,
                role,
                status,
                created_at
            FROM users
            WHERE email = :email
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'email' => strtolower(trim($email))
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    /*
    |--------------------------------------------------------------------------
    | Find User By ID
    |--------------------------------------------------------------------------
    */

    public function findById(int $id): ?array
    {
        $sql = "
            SELECT
                id,
                full_name,
                email,
                phone,
                role,
                status,
                created_at
            FROM users
            WHERE id = :id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'id' => $id
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    /*
    |--------------------------------------------------------------------------
    | Create User
    |--------------------------------------------------------------------------
    */

    public function create(array $data): int
    {
        $fullName = trim($data['full_name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $password = $data['password'] ?? '';
        $phone = trim($data['phone'] ?? '');
        $role = $data['role'] ?? 'job_seeker';

        if ($fullName === '') {
            throw new InvalidArgumentException(
                'Full name is required.'
            );
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                'A valid email address is required.'
            );
        }

        if (!is_string($password) || strlen($password) < 8) {
            throw new InvalidArgumentException(
                'Password must contain at least 8 characters.'
            );
        }

        // Public registration must never create administrators.
        if (!in_array($role, ['job_seeker', 'employer'], true)) {
            throw new InvalidArgumentException(
                'Invalid registration role.'
            );
        }

        $hashedPassword = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $sql = "
            INSERT INTO users (
                full_name,
                email,
                password,
                phone,
                role,
                status
            )
            VALUES (
                :full_name,
                :email,
                :password,
                :phone,
                :role,
                'active'
            )
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'full_name' => $fullName,
            'email' => $email,
            'password' => $hashedPassword,
            'phone' => $phone !== '' ? $phone : null,
            'role' => $role
        ]);

        return (int) $this->db->lastInsertId();
    }

    /*
    |--------------------------------------------------------------------------
    | Check Email Exists
    |--------------------------------------------------------------------------
    */

    public function emailExists(string $email): bool
    {
        $stmt = $this->db->prepare(
            "SELECT id FROM users WHERE email = :email LIMIT 1"
        );

        $stmt->execute([
            'email' => strtolower(trim($email))
        ]);

        return (bool) $stmt->fetchColumn();
    }
}


<?php

class Company
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Find the company belonging to an employer.
     */
    public function findByEmployer(int $userId): ?array
    {
        $sql = "
            SELECT c.*
            FROM companies c
            INNER JOIN employers e
                ON e.company_id = c.id
            WHERE e.user_id = :user_id
              AND c.created_by = :created_by
            LIMIT 1
        ";

        $statement = $this->db->prepare($sql);
        $statement->execute([
            'user_id' => $userId,
            'created_by' => $userId
        ]);

        $company = $statement->fetch();

        return $company ?: null;
    }

    /**
     * Create or update an employer's company.
     */
    public function save(int $userId, array $data): int
    {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                "SELECT id, company_id
                 FROM employers
                 WHERE user_id = :user_id
                 LIMIT 1
                 FOR UPDATE"
            );

            $statement->execute(['user_id' => $userId]);
            $employer = $statement->fetch();

            if (!$employer) {
                throw new RuntimeException('Employer profile not found.');
            }

            $companyId = $employer['company_id']
                ? (int) $employer['company_id']
                : null;

            if ($companyId !== null) {

                $sql = "
                    UPDATE companies
                    SET company_name = :company_name,
                        industry = :industry,
                        description = :description,
                        website = :website,
                        email = :email,
                        phone = :phone,
                        logo = :logo,
                        address = :address,
                        country = :country
                    WHERE id = :id
                      AND created_by = :created_by
                ";

                $statement = $this->db->prepare($sql);

                $statement->execute([
                    'company_name' => $data['company_name'],
                    'industry' => $data['industry'] ?: null,
                    'description' => $data['description'] ?: null,
                    'website' => $data['website'] ?: null,
                    'email' => $data['email'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'logo' => $data['logo'],
                    'address' => $data['address'] ?: null,
                    'country' => $data['country'] ?: null,
                    'id' => $companyId,
                    'created_by' => $userId
                ]);

                if ($statement->rowCount() === 0) {
                    $check = $this->db->prepare(
                        "SELECT id FROM companies
                         WHERE id = :id AND created_by = :created_by"
                    );

                    $check->execute([
                        'id' => $companyId,
                        'created_by' => $userId
                    ]);

                    if (!$check->fetch()) {
                        throw new RuntimeException(
                            'Company ownership verification failed.'
                        );
                    }
                }
            } else {

                $sql = "
                    INSERT INTO companies (
                        created_by,
                        company_name,
                        industry,
                        description,
                        website,
                        email,
                        phone,
                        logo,
                        address,
                        country,
                        verification_status
                    ) VALUES (
                        :created_by,
                        :company_name,
                        :industry,
                        :description,
                        :website,
                        :email,
                        :phone,
                        :logo,
                        :address,
                        :country,
                        'pending'
                    )
                ";

                $statement = $this->db->prepare($sql);

                $statement->execute([
                    'created_by' => $userId,
                    'company_name' => $data['company_name'],
                    'industry' => $data['industry'] ?: null,
                    'description' => $data['description'] ?: null,
                    'website' => $data['website'] ?: null,
                    'email' => $data['email'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'logo' => $data['logo'],
                    'address' => $data['address'] ?: null,
                    'country' => $data['country'] ?: null
                ]);

                $companyId = (int) $this->db->lastInsertId();

                $link = $this->db->prepare(
                    "UPDATE employers
                     SET company_id = :company_id
                     WHERE id = :employer_id"
                );

                $link->execute([
                    'company_id' => $companyId,
                    'employer_id' => $employer['id']
                ]);
            }

            $this->db->commit();

            return $companyId;
        } catch (Throwable $exception) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }
}

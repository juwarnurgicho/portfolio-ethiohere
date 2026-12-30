
<?php

/**
 * ============================================================
 * EthioHire - Job Model
 * ============================================================
 *
 * Responsibilities:
 * 1. Get employer ID
 * 2. Get job categories
 * 3. Get ENUM values
 * 4. Create jobs
 * 5. Update jobs
 * 6. Delete jobs
 * 7. Get employer jobs
 * 8. Search approved jobs
 * 9. Get approved job details
 *
 */

class Job
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * ========================================================
     * GET EMPLOYER ID
     * ========================================================
     */
    public function getEmployerId(int $userId): ?int
    {
        $sql = "
            SELECT id
            FROM employers
            WHERE user_id = :user_id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'user_id' => $userId
        ]);

        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /**
     * ========================================================
     * GET ALL JOB CATEGORIES
     * ========================================================
     */
    public function getCategories(): array
    {
        $sql = "
            SELECT
                id,
                category_name,
                description
            FROM job_categories
            ORDER BY category_name ASC
        ";

        $stmt = $this->db->query($sql);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * ========================================================
     * GET ENUM VALUES
     * ========================================================
     */
    public function getEnumValues(string $column): array
    {
        $allowedColumns = [
            'employment_type',
            'workplace_type'
        ];

        if (!in_array($column, $allowedColumns, true)) {
            throw new InvalidArgumentException(
                'Invalid column name.'
            );
        }

        $stmt = $this->db->query(
            "SHOW COLUMNS FROM jobs LIKE " .
                $this->db->quote($column)
        );

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$row ||
            !preg_match('/^enum\((.*)\)$/i', $row['Type'], $matches)
        ) {
            return [];
        }

        return str_getcsv(
            $matches[1],
            ',',
            "'",
            '\\'
        );
    }

    /**
     * ========================================================
     * CREATE NEW JOB
     * ========================================================
     *
     * New jobs automatically receive pending status.
     */
    public function create(int $employerId, array $data): int
    {
        $sql = "
            INSERT INTO jobs (
                employer_id,
                category_id,
                title,
                description,
                requirements,
                responsibilities,
                employment_type,
                workplace_type,
                location,
                country,
                salary_min,
                salary_max,
                currency,
                deadline,
                status
            ) VALUES (
                :employer_id,
                :category_id,
                :title,
                :description,
                :requirements,
                :responsibilities,
                :employment_type,
                :workplace_type,
                :location,
                :country,
                :salary_min,
                :salary_max,
                :currency,
                :deadline,
                'pending'
            )
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'employer_id'      => $employerId,
            'category_id'      => $data['category_id'],
            'title'            => trim($data['title']),
            'description'      => trim($data['description']),
            'requirements'     => $data['requirements'] ?? null,
            'responsibilities' => $data['responsibilities'] ?? null,
            'employment_type'  => $data['employment_type'],
            'workplace_type'   => $data['workplace_type'],
            'location'         => $data['location'] ?? null,
            'country'          => $data['country'] ?? 'Ethiopia',
            'salary_min'       => $data['salary_min'] ?? null,
            'salary_max'       => $data['salary_max'] ?? null,
            'currency'         => $data['currency'] ?? 'ETB',
            'deadline'         => !empty($data['deadline'])
                ? $data['deadline']
                : null
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * ========================================================
     * GET JOBS BY EMPLOYER
     * ========================================================
     */
    public function getByEmployer(int $employerId): array
    {
        $sql = "
            SELECT
                j.*,
                c.category_name
            FROM jobs j
            LEFT JOIN job_categories c
                ON c.id = j.category_id
            WHERE j.employer_id = :employer_id
            ORDER BY j.created_at DESC
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'employer_id' => $employerId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * ========================================================
     * FIND EMPLOYER-OWNED JOB
     * ========================================================
     */
    public function findOwnedJob(
        int $jobId,
        int $employerId
    ): ?array {

        $sql = "
            SELECT *
            FROM jobs
            WHERE id = :job_id
              AND employer_id = :employer_id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'job_id' => $jobId,
            'employer_id' => $employerId
        ]);

        $job = $stmt->fetch(PDO::FETCH_ASSOC);

        return $job ?: null;
    }

    /**
     * ========================================================
     * UPDATE EMPLOYER JOB
     * ========================================================
     *
     * Updated jobs return to pending for admin review.
     */
    public function update(
        int $jobId,
        int $employerId,
        array $data
    ): bool {

        $sql = "
            UPDATE jobs
            SET
                category_id = :category_id,
                title = :title,
                description = :description,
                requirements = :requirements,
                responsibilities = :responsibilities,
                employment_type = :employment_type,
                workplace_type = :workplace_type,
                location = :location,
                country = :country,
                salary_min = :salary_min,
                salary_max = :salary_max,
                currency = :currency,
                deadline = :deadline,
                status = 'pending',
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :job_id
              AND employer_id = :employer_id
        ";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            'category_id'      => $data['category_id'],
            'title'            => trim($data['title']),
            'description'      => trim($data['description']),
            'requirements'     => $data['requirements'] ?? null,
            'responsibilities' => $data['responsibilities'] ?? null,
            'employment_type'  => $data['employment_type'],
            'workplace_type'   => $data['workplace_type'],
            'location'         => $data['location'] ?? null,
            'country'          => $data['country'] ?? 'Ethiopia',
            'salary_min'       => $data['salary_min'] ?? null,
            'salary_max'       => $data['salary_max'] ?? null,
            'currency'         => $data['currency'] ?? 'ETB',
            'deadline'         => !empty($data['deadline'])
                ? $data['deadline']
                : null,
            'job_id' => $jobId,
            'employer_id' => $employerId
        ]);
    }

    /**
     * ========================================================
     * DELETE EMPLOYER JOB
     * ========================================================
     */
    public function delete(
        int $jobId,
        int $employerId
    ): bool {

        $sql = "
            DELETE FROM jobs
            WHERE id = :job_id
              AND employer_id = :employer_id
        ";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            'job_id' => $jobId,
            'employer_id' => $employerId
        ]);
    }

    /**
     * ========================================================
     * SEARCH APPROVED JOBS
     * ========================================================
     *
     * Public users can only see approved, non-expired jobs.
     */
    public function searchApprovedJobs(
        string $keyword = '',
        string $location = '',
        int $categoryId = 0,
        string $employmentType = ''
    ): array {

        $sql = "
            SELECT
                j.id,
                j.title,
                j.description,
                j.location,
                j.country,
                j.employment_type,
                j.workplace_type,
                j.salary_min,
                j.salary_max,
                j.currency,
                j.created_at,
                j.deadline,
                c.company_name,
                c.logo,
                cat.category_name
            FROM jobs j
            INNER JOIN employers emp
                ON emp.id = j.employer_id
            LEFT JOIN companies c
                ON c.id = emp.company_id
            LEFT JOIN job_categories cat
                ON cat.id = j.category_id
            WHERE j.status = 'approved'
              AND (
                  j.deadline IS NULL
                  OR j.deadline >= CURDATE()
              )
        ";

        $params = [];

        if ($keyword !== '') {

            $sql .= "
                AND (
                    j.title LIKE :keyword_title
                    OR j.description LIKE :keyword_description
                    OR j.requirements LIKE :keyword_requirements
                )
            ";

            $searchTerm = '%' . $keyword . '%';

            $params['keyword_title'] = $searchTerm;
            $params['keyword_description'] = $searchTerm;
            $params['keyword_requirements'] = $searchTerm;
        }

        if ($location !== '') {

            $sql .= "
                AND (
                    j.location LIKE :location
                    OR j.country LIKE :country
                )
            ";

            $locationTerm = '%' . $location . '%';

            $params['location'] = $locationTerm;
            $params['country'] = $locationTerm;
        }

        if ($categoryId > 0) {

            $sql .= "
                AND j.category_id = :category_id
            ";

            $params['category_id'] = $categoryId;
        }

        if ($employmentType !== '') {

            $sql .= "
                AND j.employment_type = :employment_type
            ";

            $params['employment_type'] = $employmentType;
        }

        $sql .= "
            ORDER BY j.created_at DESC
            LIMIT 20
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * ========================================================
     * FIND ONE APPROVED JOB
     * ========================================================
     *
     * Used by job_details.php.
     */
    public function findApprovedJob(int $jobId): ?array
    {
        $sql = "
            SELECT
                j.*,
                c.company_name,
                c.logo,
                c.industry,
                c.description AS company_description,
                c.website,
                c.email AS company_email,
                cat.category_name
            FROM jobs j
            INNER JOIN employers emp
                ON emp.id = j.employer_id
            LEFT JOIN companies c
                ON c.id = emp.company_id
            LEFT JOIN job_categories cat
                ON cat.id = j.category_id
            WHERE j.id = :job_id
              AND j.status = 'approved'
              AND (
                  j.deadline IS NULL
                  OR j.deadline >= CURDATE()
              )
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'job_id' => $jobId
        ]);

        $job = $stmt->fetch(PDO::FETCH_ASSOC);

        return $job ?: null;
    }
}

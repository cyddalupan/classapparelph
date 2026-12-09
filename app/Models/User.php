<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone',
        'address',
        'company_name',
        'tax_id',
        'is_active',
        'last_login_at',
        'username',
        'employee_id',
        'department',
        'sales_target',
        'commission_rate',
        'hire_date',
        'supervisor',
        'avatar',
        'position',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'sales_target' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'hire_date' => 'date',
        ];
    }

    /**
     * Check if user has admin role
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if user has staff role
     */
    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }

    /**
     * Check if user has customer role
     */
    public function isCustomer(): bool
    {
        return $this->role === 'customer';
    }

    /**
     * Check if user has sales agent role
     * NOTE: 'hr_accountant_agent' (HR/Accountant/Agent) is treated as a sales agent
     * so it inherits ALL Sales Agent features (own customers/sales/layout/calendar).
     */
    public function isSalesAgent(): bool
    {
        return $this->role === 'sales_agent'
            || $this->role === 'sales_representative'
            || $this->role === 'hr_accountant_agent';
    }

    /**
     * Pricing tier: gumagamit ba ng AGENT pricing ang user?
     * Per-user override (`users.price_tier`); default 'sales'.
     * Sales price → default; Agent price → 'agent'.
     */
    public function usesAgentPricing(): bool
    {
        return ($this->price_tier ?? 'sales') === 'agent';
    }

    /**
     * Naka-link na account (parehong tao, magkaibang account — hal. Sales Agent <-> Agent).
     */
    public function linkedUser()
    {
        return $this->belongsTo(User::class, 'linked_user_id');
    }

    /**
     * May naka-link na account ba (kaya may account switcher)?
     */
    public function canSwitchAccount(): bool
    {
        return !is_null($this->linked_user_id);
    }

    /**
     * Check if user has sales representative role
     */
    public function isSalesRepresentative(): bool
    {
        return $this->role === 'sales_representative';
    }

    /**
     * Check if user has procurement role
     */
    public function isProcurement(): bool
    {
        return $this->role === 'procurement';
    }

    /**
     * Check if user has artist role
     */
    public function isArtist(): bool
    {
        return $this->role === 'artist';
    }

    /**
     * Check if user has GA (Graphic Artist / GA Agent) role
     */
    /**
     * (2026-11-30, Andrew) GA (Mark Lorenz) at QA (Mary Ann) ay pwedeng pumasok sa
     * sariling Dashboard para makita ang bagong "Production Queue TV" button.
     * Id-based — hindi lumalawak sa lahat ng GA/QA.
     */
    /**
     * (2026-12-02, Andrew) Ang Warehouse TV account ay hindi pumapasok sa Dashboard —
     * slideshow lang ang gamit. Tinatago ito sa "Main" nav ng slideshow page.
     */
    public function isQueueSlideshowOnly(): bool
    {
        $names = (array) config('production_queue.slideshow_only_usernames', ['warehouse']);

        return in_array(strtolower((string) $this->username), array_map('strtolower', $names), true);
    }

    public function canAccessDashboardForQueueTv(): bool
    {
        $ids = (array) config('production_queue.allowed_user_ids', [22, 31]);

        if ($this->isAdmin()) {
            return true;
        }

        return in_array((int) $this->id, array_map('intval', $ids), true);
    }

    public function isGa(): bool
    {
        return $this->role === 'ga';
    }

    /**
     * External GA (position "External GA"): isang GA na restricted ang access.
     * Makikita lang: Damage Reports, GA Job List (assign sa kanya na FOR FORMAT),
     * at Layout Job.
     */
    public function isExternalGa(): bool
    {
        return $this->role === 'ga'
            && str_contains(strtolower($this->position ?? ''), 'external');
    }

    /**
     * Trimmer/QA (role `trimmer_qa`): production trimmer na QA rin ang scope.
     * Restricted access — Dashboard, Damage Reports, QA Job List (SEWING/QA/DISPATCH
     * tags lang), Backjob List. Walang approval/assignment powers.
     * Added 2026-10-21 (Andrew).
     */
    public function isTrimmerQa(): bool
    {
        return $this->role === 'trimmer_qa';
    }

    /**
     * Check if user has COO role
     */
    public function isCoo(): bool
    {
        return $this->role === 'coo';
    }

    /**
     * Check if user has CPO role
     */
    public function isCpo(): bool
    {
        return $this->role === 'cpo';
    }

    public function isCmo(): bool
    {
        return $this->role === 'cmo';
    }

    /**
     * Kanban viewer with full features, pero HINDI pwedeng mag-tick ng
     * Production Slip at Freebie Slip checkboxes, at hindi pwedeng
     * mag-comment (comment box / Send button / Parts section).
     * Andrew 2026-11-13: CPO (Jemel Solana) at CMO (AJ Lastima).
     */
    public function isKanbanReadOnlySlip(): bool
    {
        return $this->isCpo() || $this->isCmo();
    }

    /**
     * GA-only privilege para sa CPO/CMO accounts (Andrew 2026-11-26).
     * Si AJ Lastima (CMO) ay kailangang makapag-tick ng GA sa Production at
     * Additional Slip — pero read-only pa rin sa QA1/QA2 at comments.
     *
     * Allow-list lang ito para hindi bumukas ang CPO/CMO ng wala sa utos.
     */
    public function canTickGaSlip(): bool
    {
        if (!$this->isKanbanReadOnlySlip()) {
            return false;
        }
        $allowed = (array) config('production.ga_slip_cpo_cmo_user_ids', [11]);
        return in_array((int) $this->id, array_map('intval', $allowed), true);
    }

    /**
     * Board Member — users na ang position/title ay may "BOARD MEMBER".
     * Gate ito para sa Board Member page (side nav). Andrew 2026-09-30.
     */
    public function isBoardMember(): bool
    {
        return str_contains(strtoupper($this->position ?? ''), 'BOARD MEMBER');
    }

    public function isProdManager(): bool
    {
        return $this->role === 'prod_manager';
    }

    /**
     * Production dashboard scope (Andrew 2026-11-08).
     *
     * Returns the department CODES a user is allowed to view on /production.
     * null  = no restriction (Overview — all departments).
     * array = locked to those departments only, at walang switcher.
     *
     * - Class Production Manager / QA  -> ['class'] (existing behaviour)
     * - users.department = 'iPrint'    -> ['iprint']
     * - users.department = 'Consol'    -> ['consol']
     * Other department values are ignored para walang mabagong access sa iba.
     */
    public function productionDeptScope(): ?array
    {
        // Unahin ang explicit na department sa account (iPrint/Consol) — para kahit anong role,
        // tama ang scope. Class manager/QA (department = Class) ay Class pa rin. (Andrew 2026-11-08)
        $dept = strtolower(trim((string) ($this->department ?? '')));
        // Dept manager (extra role) → sariling department lang
        if ($this->isIprintManager()) return ['iprint'];
        if ($this->isConsolManager()) return ['consol'];
        if (in_array($dept, ['iprint', 'consol'], true)) {
            return [$dept];
        }
        if ($this->isClassScoped()) {
            return ['class'];
        }
        return null;
    }

    /**
     * Extra roles — karagdagang role sa ibabaw ng `role` column (Andrew 2026-11-08).
     * Halimbawa: sales_agent na += iPrint Manager → role=sales_agent, extra_roles=["iprint_manager"].
     * Nananatili lahat ng features ng original role, dinadagdag lang ang bagong responsibilidad.
     */
    public function extraRoles(): array
    {
        $raw = $this->extra_roles ?? null;
        if (is_array($raw)) return $raw;
        $decoded = json_decode((string) $raw, true);
        if (is_array($decoded)) return array_values(array_filter($decoded, 'is_string'));
        // Backward-safe: comma-separated fallback
        if (is_string($raw) && trim($raw) !== '') {
            return array_values(array_filter(array_map('trim', explode(',', $raw))));
        }
        return [];
    }

    public function hasExtraRole(string $role): bool
    {
        return in_array($role, $this->extraRoles(), true);
    }

    /**
     * Department manager (iPrint / Consol) — manager-level duties pero naka-scope sa dept niya.
     * Hindi ito ginagawang full `manager` role: nananatili ang dating role/features.
     */
    public function isDeptManager(): bool
    {
        return $this->hasExtraRole('iprint_manager') || $this->hasExtraRole('consol_manager');
    }

    public function isIprintManager(): bool
    {
        return $this->hasExtraRole('iprint_manager');
    }

    /**
     * (2026-12-05, Andrew) Puwedeng mag-APPROVE ng iPrint change requests
     * (Reprocess Order at Add Product) — iPrint Manager lang, at naka-scope
     * sa iPrint na benta. Nananatiling `manager` ang full `isManager()`;
     * ito ay pandagdag na permission lang, walang binabago sa ibang role.
     */
    public function canApproveIprintChanges(): bool
    {
        if (!$this->isIprintManager()) {
            return false;
        }
        // Kung admin/manager/COO na siya, hayaan na ang dating gate ang humawak.
        return true;
    }

    /**
     * Approver para sa change request ng isang sale: full manager/COO/CEO,
     * O iPrint Manager na ang sale ay iPrint din. Ginagamit ng approve/reject.
     */
    public function canApproveChangesFor($sale): bool
    {
        if ($this->isManager() || $this->isCoo()) {
            return true;
        }
        if (!$this->isIprintManager()) {
            return false;
        }
        $saleDeptId = is_object($sale) ? ($sale->department_id ?? null) : null;
        $saleDeptName = is_object($sale) ? strtolower(trim((string) ($sale->department_name ?? ''))) : '';
        if ($saleDeptId !== null && (int) $saleDeptId === (int) $this->scopedDepartmentId()) {
            return true;
        }
        return $saleDeptName !== '' && str_contains($saleDeptName, 'iprint');
    }

    public function isConsolManager(): bool
    {
        return $this->hasExtraRole('consol_manager');
    }

    /**
     * Department ID na saklaw ng account (Andrew 2026-11-08).
     *  - Class Production Manager / QA → 4
     *  - users.department = iPrint / Consol → 1 / 2
     *  - CEO / COO / admin / walang dept → null (walang restriction)
     * Ginagamit ng server-side guards (list, status, bell, request-time).
     */
    public function scopedDepartmentId(): ?int
    {
        $keys = $this->productionDeptScope();
        if (!$keys) return null;
        $map = ['iprint' => 1, 'consol' => 2, 'cinco' => 3, 'class' => 4, 'mto' => 5, 'other' => 6];
        return $map[$keys[0]] ?? null;
    }

    /**
     * Check if user has QA (Quality Assurance / Sales Agent) role.
     * QA is configured like the Class Production Manager but with
     * restricted features (no dashboard, delay list, feedback list,
     * bell buttons, reprocess/add-on approval, refunds, calendar drag).
     */
    public function isQa(): bool
    {
        return $this->role === 'qa';
    }

    /**
     * Class-department-scoped roles: prod_manager + QA.
     * Both see ONLY the Class department (department_id = 4) sales.
     */
    /**
     * (2026-11-27, Andrew) Iisang basehan: kung sino ang pwedeng pumasok sa
     * "My Sales Dashboard" (/sales/team). Lahat ng self-service na page ng agent
     * (My Pending Payment, My Archived, Active Jobs) ay dapat kaparehong gate,
     * para walang "Unauthorized access" sa mga user na nakaka-access ng dashboard.
     */
    public function canAccessAgentDashboard(): bool
    {
        if (!$this || !($this->id ?? null)) {
            return false;
        }

        return $this->isSalesAgent()
            || $this->isSalesRepresentative()
            || $this->isAdmin()
            || $this->isCoo()
            || $this->isCpo()
            || $this->isCmo()
            || $this->isQa()
            // Nagbebenta rin / may sariling sale — dapat may access kahit anong role.
            || \App\Models\PrototypeSale::where('sales_agent_id', $this->id)->exists();
    }

    public function isClassScoped(): bool
    {
        if ($this->role === 'qa') {
            return true;
        }
        if ($this->role !== 'prod_manager') {
            return false;
        }
        // prod_manager na naka-assign sa iPrint/Consol ay HINDI Class-scoped — sariling dept
        // ang scope niya (Andrew 2026-11-08). Walang dept o Class → Class pa rin (dating behavior).
        $dept = strtolower(trim((string) ($this->department ?? '')));
        return $dept === '' || $dept === 'class';
    }

    /**
     * Accountant — verifies payment review requests (balance close-out):
     * proof image check, then ACCEPT (zeroes balance → unlocks DONE)
     * or REJECT (required reason). Accepted requests go to CEO/COO queue.
     */
    public function isAccountant(): bool
    {
        return $this->role === 'accountant' || $this->role === 'hr_accountant_agent';
    }

    /**
     * HR/Accountant/Agent — combined role.
     * Agent (like Sales Agent) + Accountant (payment review + payment verification).
     * HR is title-only for now (no HR features yet).
     */
    public function isHrAccountantAgent(): bool
    {
        return $this->role === 'hr_accountant_agent';
    }

    /**
     * Manager-level access: admins, 'manager' role, and production managers.
     * Used by add-on approval, change/reprocess approval, refunds, etc.
     */
    public function isManager(): bool
    {
        return in_array($this->role, ['admin', 'manager', 'prod_manager']);
    }

    /**
     * Get the user's avatar URL (or null when none uploaded).
     */
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar ? asset('storage/' . $this->avatar) : null;
    }

    /**
     * Get the user's first name (first word of the full name).
     */
    public function getFirstNameAttribute(): string
    {
        return trim(explode(' ', $this->name)[0]) ?: $this->name;
    }

    /**
     * Get the display name: position (e.g. C.E.O.) when set, otherwise the name.
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->position ?: $this->name;
    }

    /**
     * Get a short label: "First Name - Position" (e.g. Andrew - C.E.O.)
     * when a position is set, otherwise the full name. Used in comments,
     * creation info and notifications so the full name isn't shown.
     */
    public function getDisplayLabelAttribute(): string
    {
        if ($this->position) {
            return $this->first_name . ' - ' . $this->position;
        }
        return $this->name;
    }

    /**
     * Check if user can input sales
     */
    public function canInputSales(): bool
    {
        return in_array($this->role, ['admin', 'staff', 'sales_agent', 'sales_representative', 'coo', 'cpo', 'cmo']);
    }

    /**
     * Get sales agents (for dropdowns, etc.)
     */
    public static function salesAgents()
    {
        return self::whereIn('role', ['sales_agent', 'sales_representative'])
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get();
    }
}

<?php
/**
 * The list of every access-controlled module and action, and each staff role's DEFAULT grants. This is
 * code: it changes when a developer adds a module, together with that module's require_permission()
 * calls. The Administrator edits the role_permissions TABLE at runtime, seeded from
 * permission_default_grants() by scripts/migrations/migrate-permissions.php (re-run it after changing
 * this file; it only adds missing rows).
 * Key format: "<module>.<action>", e.g. "residents.edit".
 * Not in here on purpose: Staff Accounts, Backup & Restore, Role Permissions and the Audit Trail stay
 * behind require_role() and can never be granted or revoked through the UI (that keeps "the System
 * Administrator is not a super-user" enforceable). The Administrator's own fixed access
 * (ADMIN_FIXED_PERMISSIONS in includes/permissions.php) has no role_permissions row.
 */

require_once __DIR__ . '/constants.php';

/**
 * Every editable module, in display order, grouped for the matrix UI.
 *
 * @return array<string, array{
 *     label: string,
 *     group: string,
 *     route: string,
 *     actions: array<string,string>   // action key => human label
 * }>
 */
function permission_modules(): array
{
    $crud = ['view' => 'View and search', 'add' => 'Add', 'edit' => 'Edit', 'archive' => 'Archive'];

    return [
        // ---- Records -------------------------------------------------
        'residents' => [
            'label'   => 'Residents',
            'group'   => 'Records',
            'route'   => '/modules/admin/residents/index.php',
            // No Add: a resident enters through Census Review, BHW intake or Walk-in Registration (2026-11, user decision).
            'actions' => ['view' => $crud['view'], 'edit' => $crud['edit'], 'archive' => $crud['archive'], 'weed' => 'Mark as deceased or moved out', 'detail' => "View a resident's record (read-only)"],
        ],
        'households' => [
            'label'   => 'Households',
            'group'   => 'Records',
            'route'   => '/modules/admin/households/index.php',
            'actions' => $crud,
        ],
        'blotters' => [
            'label'   => 'Blotter Records',
            'group'   => 'Records',
            'route'   => '/modules/admin/blotters/index.php',
            'actions' => $crud,
        ],
        'dispute_settlements' => [
            'label'   => 'Dispute Settlement Records',
            'group'   => 'Records',
            'route'   => '/modules/admin/dispute-settlements/index.php',
            'actions' => $crud,
        ],
        'officials' => [
            'label'   => 'Barangay Employee',
            'group'   => 'Records',
            'route'   => '/modules/admin/officials/index.php',
            'actions' => $crud,
        ],

        // ---- Services (staff side) ---------------------------------
        'document_requests' => [
            'label'   => 'Document Requests',
            'group'   => 'Requests & Services',
            'route'   => '/modules/admin/document-requests/index.php',
            // add / edit / process (the Submitted -> Evaluation -> Completed
            // review flow) were retired by the 2026-10 revision
            // (docs/plans/DOCREQ_REVISION_PLAN.md, Phases 3 and 5).
            'actions' => [
                'view'       => 'View issued documents',
                'revoke'     => 'Revoke a document or archive an unpaid request',
            ],
        ],
        // 2026-10 revision: walk-ins are issued on the spot from their own
        // tab (docs/plans/DOCREQ_REVISION_PLAN.md §5.2). The page itself lands in
        // Phase 3; the key exists now so it can be seeded and toggled.
        'document_walkin' => [
            'label'   => 'Walk-in Issuance',
            'group'   => 'Requests & Services',
            'route'   => '/modules/admin/document-requests/walkin.php',
            'actions' => [
                'issue' => 'Issue and print a walk-in document',
            ],
        ],
        'resident_verification' => [
            'label'   => 'Resident Verification',
            'group'   => 'Records',
            'route'   => '/modules/admin/resident-verification/index.php',
            'actions' => [
                'view'   => 'View pending registrations',
                'decide' => 'Approve or reject a registration',
            ],
        ],
        'census_account' => [
            'label'   => 'Census Website Accounts',
            'group'   => 'Census',
            'route'   => '/modules/admin/survey-rounds/index.php',
            'actions' => [
                'register' => "Set up a resident's website account during field work",
            ],
        ],
        'resident_walkin' => [
            'label'   => 'Walk-in Registration',
            'group'   => 'Records',
            'route'   => '/modules/admin/walk-in-registration/index.php',
            'actions' => [
                'register' => 'Register a resident in person (temporary password)',
            ],
        ],
        'survey_review' => [
            'label'   => 'Census Review',
            'group'   => 'Census',
            'route'   => '/modules/admin/survey-review/index.php',
            'actions' => [
                'view'   => 'View census submissions',
                'intake' => 'Encode a Health Worker-assisted census',
                'decide' => 'Approve or reject a census submission',
            ],
        ],
        // The household sweep a DILG request triggers (includes/survey-rounds.php). Only the BHW does field work
        // and marks households counted; the Chairman schedules and closes a round (a Head BHW can also close it).
        'survey_rounds' => [
            'label'   => 'Census Rounds',
            'group'   => 'Census',
            'route'   => '/modules/admin/survey-rounds/index.php',
            'actions' => [
                'view'   => 'View rounds and household coverage',
                'mark'   => 'Mark households counted in a scheduled round',
                'manage' => 'Schedule and close a round',
            ],
        ],
        // 2026-10-12: which Health Worker covers each sitio. Everyone here may look; only the Head BHW
        // (users.is_head_bhw, not a role permission) may change it (includes/sitios.php, is_head_bhw()),
        // and only the Chairman chooses who the Head BHW is.
        'sitio_bhw' => [
            'label'   => 'Sitio Health Workers',
            'group'   => 'Census',
            'route'   => '/modules/admin/sitio-bhw/index.php',
            'actions' => [
                'view' => 'View which Health Worker covers each sitio',
                'head' => 'Choose the Head Health Worker',
            ],
        ],
        'court_reservations' => [
            'label'   => 'Court Reservations',
            'group'   => 'Requests & Services',
            'route'   => '/modules/admin/court-reservations/index.php',
            'actions' => [
                'view'          => 'View reservations and calendar',
                // 2026-10 revision: replaces 'decide' (approve/reject); no
                // staff approval any more. Renamed in role_permissions by
                // scripts/migrations/migrate-court-revision.php.
                'manage'        => 'Cancel, reschedule or mark refunded',
                'blocked_dates' => 'Add or remove blocked dates',
            ],
        ],
        'announcements' => [
            'label'   => 'Announcements',
            'group'   => 'Requests & Services',
            'route'   => '/modules/admin/announcements/index.php',
            'actions' => $crud,
        ],

        // ---- Revenue ----------------------------------------------
        'revenue' => [
            'label'   => 'Revenue',
            'group'   => 'Records',
            'route'   => '/modules/admin/revenue/index.php',
            'actions' => ['view' => 'View transactions'],
        ],
        'document_settings' => [
            'label'   => 'Fees, Validity & Purposes',
            'group'   => 'Settings',
            'route'   => '/modules/admin/document-settings/index.php',
            // Also gates Settings -> Document Purposes (2026-10 revision,
            // docs/plans/DOCREQ_REVISION_PLAN.md §8): same people, same kind of
            // resident-facing service content.
            'actions' => [
                'edit' => 'Edit document purposes',
                'fees' => 'Change fees and document validity periods',
            ],
        ],

        // ---- Settings -----------------------------------------------
        'blotter_reasons' => [
            'label'   => 'Blotter Reasons',
            'group'   => 'Settings',
            'route'   => '/modules/admin/blotter-reasons/index.php',
            'actions' => ['edit' => 'Manage blotter reasons'],
        ],
        'rejection_reasons' => [
            'label'   => 'Rejection Reasons',
            'group'   => 'Settings',
            'route'   => '/modules/admin/rejection-reasons/index.php',
            'actions' => ['edit' => 'Manage registration rejection reasons'],
        ],
        'civil_statuses' => [
            'label'   => 'Civil Statuses',
            'group'   => 'Settings',
            'route'   => '/modules/admin/civil-statuses/index.php',
            'actions' => ['edit' => 'Manage civil statuses'],
        ],
        'religions' => [
            'label'   => 'Religions',
            'group'   => 'Settings',
            'route'   => '/modules/admin/religions/index.php',
            'actions' => ['edit' => 'Manage religions'],
        ],
        'barangay_settings' => [
            'label'   => 'Barangay Information',
            'group'   => 'Settings',
            'route'   => '/modules/admin/barangay-settings/index.php',
            'actions' => [
                'edit'      => 'Edit contact info, letterhead seals and court hours',
                // 2026-10: the Punong Barangay's name + signature on issued
                // documents (includes/document-signatory.php). Its own key,
                // default Chairman only: it's the Chairman's own mark.
                'signature' => 'Change the Punong Barangay name and signature on documents',
            ],
        ],
        // 2026-10: how long personal data is kept before the daily
        // retention job deletes it (includes/data-retention.php). Its own
        // key, not barangay_settings.edit, so the Administrator can narrow
        // who may SHORTEN a deletion period without touching contact info.
        'data_retention' => [
            'label'   => 'Data Retention',
            'group'   => 'Settings',
            'route'   => '/modules/admin/data-retention/index.php',
            'actions' => ['edit' => 'Change how long records are kept'],
        ],

        // ---- CBMR: the quarterly report the BHWs submit (2026-10-09) ----
        // Totals only, no per-person health data (includes/cbmr.php).
        'cbmr' => [
            'label'   => 'CBMR (Community Based Monitoring Report)',
            'group'   => 'Reports',
            'route'   => '/modules/admin/cbmr/index.php',
            'actions' => [
                'view'   => 'View and print',
                'edit'   => 'Start a quarter and enter its totals',
                'submit' => 'Submit a quarter (locks it)',
                'reopen' => 'Reopen a submitted quarter to correct it',
            ],
        ],

        // ---- Reports (each individually toggleable) ---------------
        'report_population' => [
            'label'   => 'Population',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/population.php',
            'actions' => ['view' => 'View and print'],
        ],
        'report_gender' => [
            'label'   => 'Gender List',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/gender.php',
            'actions' => ['view' => 'View and print'],
        ],
        'report_voter' => [
            'label'   => 'Voter Status',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/voter-status.php',
            'actions' => ['view' => 'View and print'],
        ],
        'report_senior' => [
            'label'   => 'Senior Citizen',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/senior-citizen.php',
            'actions' => ['view' => 'View and print'],
        ],
        'report_blotter' => [
            'label'   => 'Blotter',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/blotter.php',
            'actions' => ['view' => 'View and print'],
        ],
        'report_deceased' => [
            'label'   => 'Deceased Residents',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/deceased.php',
            'actions' => ['view' => 'View and print'],
        ],
        'report_vaccination' => [
            'label'   => 'Vaccination',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/vaccination.php',
            'actions' => ['view' => 'View and print'],
        ],
        'report_employment' => [
            'label'   => 'Employment',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/employment.php',
            'actions' => ['view' => 'View and print'],
        ],
        // 2026-10-09: page 2 of the barangay's Data of Household form, counted
        // from the roster (docs/plans/CENSUS_FIELDS_PLAN.md 7.3). Also granted to
        // the BHW by default, who is otherwise kept out of reports.
        // 2026-10-09: the list the barangay gives ALS (name, age, education,
        // sitio, contact). Same access as the household-composition report.
        'report_education' => [
            'label'   => 'Educational Attainment',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/education.php',
            'actions' => ['view' => 'View and print'],
        ],
        'report_household_composition' => [
            'label'   => 'Household Composition',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/household-composition.php',
            'actions' => ['view' => 'View and print'],
        ],
    ];
}

/**
 * Flat list of every valid permission key ("<module>.<action>").
 *
 * @return string[]
 */
function permission_all_keys(): array
{
    $keys = [];
    foreach (permission_modules() as $mod => $meta) {
        foreach (array_keys($meta['actions']) as $action) {
            $keys[] = $mod . '.' . $action;
        }
    }
    return $keys;
}

/**
 * The DEFAULT grant per staff role, this reproduces exactly the
 * hardcoded require_role() matrix as it stood after the 2026-09 RBAC
 * revision, so seeding these makes the switch to data-driven checks a
 * no-op on day one. scripts/migrations/migrate-permissions.php writes these into
 * role_permissions; the 2.8.4 UI "Reset to defaults" re-applies them.
 *
 * ROLE_ADMIN is intentionally absent, see ADMIN_FIXED_PERMISSIONS in
 * includes/permissions.php. ROLE_RESIDENT is not a staff role and has
 * no RMS permissions.
 *
 * @return array<string, string[]>, role name => granted permission keys
 */
function permission_default_grants(): array
{
    $crud = fn(string $m) => ["$m.view", "$m.add", "$m.edit", "$m.archive"];
    $reports = ['report_population.view', 'report_gender.view', 'report_voter.view', 'report_senior.view', 'report_blotter.view', 'report_deceased.view', 'report_vaccination.view', 'report_employment.view', 'report_household_composition.view', 'report_education.view'];
    $docreq = [
        'document_requests.view',
        'document_requests.revoke', 'document_walkin.issue',
    ];

    // Per CLAUDE.md's role table, the Chairman gets "everything the
    // Secretary can do, plus Barangay Employee records", so build
    // Chairman's grant FROM Secretary's instead of maintaining two lists
    // that can drift apart (see 2026-09-19 RBAC review).
    $secretary_grants = array_merge(
        ['residents.view', 'residents.edit', 'residents.archive', 'residents.weed', 'residents.detail'],
        $crud('households'), $crud('blotters'), $crud('dispute_settlements'),
        $crud('announcements'),
        $docreq,
        ['revenue.view', 'document_settings.edit'],
        ['barangay_settings.edit', 'blotter_reasons.edit', 'rejection_reasons.edit', 'civil_statuses.edit', 'religions.edit'],
        ['resident_verification.view', 'resident_verification.decide', 'resident_walkin.register'],
        ['survey_review.view', 'survey_review.decide'],
        // CBMR: the BHW enters and submits it; the Chairman and Secretary
        // review, print and can reopen a submitted one (the Secretary can
        // also enter). The System Administrator has none.
        ['cbmr.view', 'cbmr.edit', 'cbmr.submit', 'cbmr.reopen'],
        ['survey_rounds.view'],
        ['sitio_bhw.view'],
        ['court_reservations.view', 'court_reservations.manage', 'court_reservations.blocked_dates'],
        $reports
    );

    return [
        // 2026-10-12 least-privilege review: money values (fees, validity, court fee) and how long personal data is kept are
        // the Chairman's; the Secretary keeps document purposes.
        ROLE_CHAIRMAN => array_merge($secretary_grants, $crud('officials'), ['barangay_settings.signature', 'document_settings.fees', 'data_retention.edit', 'sitio_bhw.head', 'survey_rounds.manage']),
        ROLE_SECRETARY => $secretary_grants,
        ROLE_BHW => [
            'survey_review.view',
            'survey_review.intake',
            // 2026-10-12: the full resident record, read-only, reached from a household's member list.
            'residents.detail',
            // 2026-10: house-to-house encoding includes setting up a
            // household and adding to it. Archiving stays with the
            // Secretary/Chairman. Existing databases get these through
            // scripts/migrations/migrate-bhw-households.php (a seeded row is never
            // overwritten by migrate-permissions.php).
            'households.view',
            'households.add',
            'households.edit',
            // 2026-10-09: the household-composition report (the roster's page 2).
            // NOT in the approved role table; confirmed by the user, adviser sign-off noted in the plan.
            'report_household_composition.view',
            'report_education.view',   // the ALS list; same sign-off note as above
            // 2026-10-09: the BHW fills in and submits the quarterly CBMR (not reopen).
            'cbmr.view', 'cbmr.edit', 'cbmr.submit',
            // 2026-10-09: the BHW does the door-to-door sweep, so sees coverage and marks households (not open / close).
            'survey_rounds.view', 'survey_rounds.mark',
            'sitio_bhw.view',
            // 2026-11 (user decision): the BHW sets up a resident's website account during field work. Not in the approved role table; confirm with the adviser.
            'census_account.register',
        ],
    ];
}

/**
 * Resident-facing e-services that the System Administrator can switch
 * on/off globally (feature flags, not RBAC). Key => human label.
 * Stored in the `feature_flags` table; default ON.
 */
function feature_flag_catalog(): array
{
    return [
        'eservice.document_request' => 'Document Request',
        'eservice.court_reservation' => 'Court Reservation',
        'eservice.survey'            => 'Online Census',
    ];
}

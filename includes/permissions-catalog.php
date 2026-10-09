<?php
/**
 * =====================================================================
 * PERMISSION CATALOG  includes/permissions-catalog.php
 * =====================================================================
 * The canonical list of every access-controlled thing in the Record
 * Management System, and the DEFAULT grant for each staff role.
 *
 * This is CODE, not data. The list of modules/actions only changes when
 * a developer adds a module  at which point this file and the module's
 * require_permission() calls change together. What the System
 * Administrator edits at runtime (module 2.8.4 Role Permissions) is the
 * `role_permissions` TABLE, which is seeded from permission_default_grants()
 * below by scripts/migrations/migrate-permissions.php.
 *
 * PERMISSION KEY FORMAT:  "<module>.<action>"   e.g. "residents.edit"
 *
 * WHAT'S NOT IN HERE (deliberately  see includes/permissions.php):
 *   - System Users (2.8.1), Backup & Restore (2.8.3), Role Permissions
 *     (2.8.4 itself), and the Audit Trail report. Those stay guarded by
 *     require_role([ROLE_ADMIN]) / require_role([ROLE_ADMIN, ROLE_CHAIRMAN])
 *     and can NEVER be granted to another role or revoked from the
 *     Administrator through the UI. That is what keeps the 2026-09
 *     "System Administrator is not a super-user" rule enforceable.
 *   - The System Administrator itself. Its access is the fixed set in
 *     includes/permissions.php (ADMIN_FIXED_PERMISSIONS); it has no row
 *     in role_permissions and no column in the permissions matrix.
 * =====================================================================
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
    $crud = ['view' => 'View & search', 'add' => 'Add', 'edit' => 'Edit', 'archive' => 'Archive'];

    return [
        // ---- Records -------------------------------------------------
        'residents' => [
            'label'   => 'Resident Records',
            'group'   => 'Records',
            'route'   => '/modules/admin/residents/index.php',
            'actions' => $crud + ['weed' => 'Weed out (mark deceased / moved-out)'],
        ],
        'households' => [
            'label'   => 'Household Records',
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
        'officials' => [
            'label'   => 'Officials & Staff Records',
            'group'   => 'Records',
            'route'   => '/modules/admin/officials/index.php',
            'actions' => $crud,
        ],

        // ---- Services (staff side) ---------------------------------
        'document_requests' => [
            'label'   => 'Document Requests',
            'group'   => 'Services',
            'route'   => '/modules/admin/document-requests/index.php',
            // add / edit / process (the Submitted -> Evaluation -> Completed
            // review flow) were retired by the 2026-10 revision
            // (docs/plans/DOCREQ_REVISION_PLAN.md, Phases 3 and 5).
            'actions' => [
                'view'       => 'View issued documents & detail',
                'revoke'     => 'Revoke an issued document / archive an unpaid request',
                'grant_copy' => 'Grant an extra printable copy',
            ],
        ],
        // 2026-10 revision: walk-ins are issued on the spot from their own
        // tab (docs/plans/DOCREQ_REVISION_PLAN.md §5.2). The page itself lands in
        // Phase 3; the key exists now so it can be seeded and toggled.
        'document_walkin' => [
            'label'   => 'Walk-in Issuance',
            'group'   => 'Services',
            'route'   => '/modules/admin/document-requests/walkin.php',
            'actions' => [
                'issue' => 'Issue & print a walk-in document',
            ],
        ],
        'resident_verification' => [
            'label'   => 'Resident Verification',
            'group'   => 'Services',
            'route'   => '/modules/admin/resident-verification/index.php',
            'actions' => [
                'view'   => 'View pending registrations',
                'decide' => 'Approve / reject a registration',
            ],
        ],
        'survey_review' => [
            'label'   => 'Survey Review',
            'group'   => 'Services',
            'route'   => '/modules/admin/survey-review/index.php',
            'actions' => [
                'view'   => 'View submission queue',
                'intake' => 'Encode a BHW-assisted survey',
                'decide' => 'Verify & merge / reject a submission',
            ],
        ],
        // 2026-10-09: the one-time household sweep a DILG request triggers
        // (includes/survey-rounds.php). The BHW marks households surveyed;
        // opening and closing a round is for the Chairman and Secretary.
        'survey_rounds' => [
            'label'   => 'Survey Rounds',
            'group'   => 'Services',
            'route'   => '/modules/admin/survey-rounds/index.php',
            'actions' => [
                'view'   => 'View rounds and household coverage',
                'mark'   => 'Mark households surveyed in an open round',
                'manage' => 'Open and close a round',
            ],
        ],
        'court_reservations' => [
            'label'   => 'Court Reservations',
            'group'   => 'Services',
            'route'   => '/modules/admin/court-reservations/index.php',
            'actions' => [
                'view'          => 'View reservations & calendar',
                // 2026-10 revision: replaces 'decide' (approve/reject); no
                // staff approval any more. Renamed in role_permissions by
                // scripts/migrations/migrate-court-revision.php.
                'manage'        => 'Cancel / reschedule / mark refunded',
                'blocked_dates' => 'Add / remove blocked dates',
            ],
        ],
        'announcements' => [
            'label'   => 'Announcements',
            'group'   => 'Services',
            'route'   => '/modules/admin/announcements/index.php',
            'actions' => $crud,
        ],

        // ---- Revenue ----------------------------------------------
        'revenue' => [
            'label'   => 'Revenue Records',
            'group'   => 'Revenue',
            'route'   => '/modules/admin/revenue/index.php',
            'actions' => ['view' => 'View transactions'],
        ],
        'document_settings' => [
            'label'   => 'Document Fee, Validity & Purpose Settings',
            'group'   => 'Revenue',
            'route'   => '/modules/admin/document-settings/index.php',
            // Also gates Settings -> Document Purposes (2026-10 revision,
            // docs/plans/DOCREQ_REVISION_PLAN.md §8): same people, same kind of
            // resident-facing service content.
            'actions' => ['edit' => 'Edit document fees, validity periods & purposes'],
        ],

        // ---- Settings -----------------------------------------------
        'barangay_settings' => [
            'label'   => 'Barangay Settings',
            'group'   => 'Settings',
            'route'   => '/modules/admin/barangay-settings/index.php',
            'actions' => [
                'edit'      => 'Edit contact info, letterhead seals & court hours',
                // 2026-10: the Punong Barangay's name + signature on issued
                // documents (includes/document-signatory.php). Its own key,
                // default Chairman only: it's the Chairman's own mark.
                'signature' => 'Change the Punong Barangay name & signature on documents',
            ],
        ],
        // 2026-10: how long personal data is kept before the daily
        // retention job deletes it (includes/data-retention.php). Its own
        // key, not barangay_settings.edit, so the Administrator can narrow
        // who may SHORTEN a deletion period without touching contact info.
        'data_retention' => [
            'label'   => 'Data Retention Periods',
            'group'   => 'Settings',
            'route'   => '/modules/admin/data-retention/index.php',
            'actions' => ['edit' => 'Change data retention periods'],
        ],

        // ---- CBMR: the quarterly report the BHWs submit (2026-10-09) ----
        // Totals only, no per-person health data (includes/cbmr.php).
        'cbmr' => [
            'label'   => 'CBMR (Quarterly Report)',
            'group'   => 'Reports',
            'route'   => '/modules/admin/cbmr/index.php',
            'actions' => [
                'view'   => 'View & print',
                'edit'   => 'Start a quarter and enter its totals',
                'submit' => 'Submit a quarter (locks it)',
                'reopen' => 'Reopen a submitted quarter to correct it',
            ],
        ],

        // ---- Reports (each individually toggleable) ---------------
        'report_population' => [
            'label'   => 'Population Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/population.php',
            'actions' => ['view' => 'View & print'],
        ],
        'report_gender' => [
            'label'   => 'Gender List Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/gender.php',
            'actions' => ['view' => 'View & print'],
        ],
        'report_voter' => [
            'label'   => 'Voter Status Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/voter-status.php',
            'actions' => ['view' => 'View & print'],
        ],
        'report_senior' => [
            'label'   => 'Senior Citizen Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/senior-citizen.php',
            'actions' => ['view' => 'View & print'],
        ],
        'report_blotter' => [
            'label'   => 'Blotter Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/blotter.php',
            'actions' => ['view' => 'View & print'],
        ],
        'report_deceased' => [
            'label'   => 'Deceased Residents Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/deceased.php',
            'actions' => ['view' => 'View & print'],
        ],
        'report_vaccination' => [
            'label'   => 'Vaccination Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/vaccination.php',
            'actions' => ['view' => 'View & print'],
        ],
        'report_employment' => [
            'label'   => 'Employment Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/employment.php',
            'actions' => ['view' => 'View & print'],
        ],
        // 2026-10-09: page 2 of the barangay's Data of Household form, counted
        // from the roster (docs/plans/CENSUS_FIELDS_PLAN.md 7.3). Also granted to
        // the BHW by default, who is otherwise kept out of reports.
        // 2026-10-09: the list the barangay gives ALS (name, age, education,
        // sitio, contact). Same access as the household-composition report.
        'report_education' => [
            'label'   => 'Educational Attainment Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/education.php',
            'actions' => ['view' => 'View & print'],
        ],
        'report_household_composition' => [
            'label'   => 'Household Composition Report',
            'group'   => 'Reports',
            'route'   => '/modules/admin/reports/household-composition.php',
            'actions' => ['view' => 'View & print'],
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
 * The DEFAULT grant per staff role  this reproduces exactly the
 * hardcoded require_role() matrix as it stood after the 2026-09 RBAC
 * revision, so seeding these makes the switch to data-driven checks a
 * no-op on day one. scripts/migrations/migrate-permissions.php writes these into
 * role_permissions; the 2.8.4 UI "Reset to defaults" re-applies them.
 *
 * ROLE_ADMIN is intentionally absent  see ADMIN_FIXED_PERMISSIONS in
 * includes/permissions.php. ROLE_RESIDENT is not a staff role and has
 * no RMS permissions.
 *
 * @return array<string, string[]>  role name => granted permission keys
 */
function permission_default_grants(): array
{
    $crud = fn(string $m) => ["$m.view", "$m.add", "$m.edit", "$m.archive"];
    $reports = ['report_population.view', 'report_gender.view', 'report_voter.view', 'report_senior.view', 'report_blotter.view', 'report_deceased.view', 'report_vaccination.view', 'report_employment.view', 'report_household_composition.view', 'report_education.view'];
    $docreq = [
        'document_requests.view',
        'document_requests.revoke', 'document_requests.grant_copy', 'document_walkin.issue',
    ];

    // Per CLAUDE.md's role table, the Chairman gets "everything the
    // Secretary can do, plus Officials & Staff records"  so build
    // Chairman's grant FROM Secretary's instead of maintaining two lists
    // that can drift apart (see 2026-09-19 RBAC review).
    $secretary_grants = array_merge(
        $crud('residents'), ['residents.weed'],
        $crud('households'), $crud('blotters'),
        $crud('announcements'),
        $docreq,
        ['revenue.view', 'document_settings.edit'],
        ['barangay_settings.edit', 'data_retention.edit'],
        ['resident_verification.view', 'resident_verification.decide'],
        ['survey_review.view', 'survey_review.decide'],
        // CBMR: the BHW enters and submits it; the Chairman and Secretary
        // review, print and can reopen a submitted one (the Secretary can
        // also enter). The System Administrator has none.
        ['cbmr.view', 'cbmr.edit', 'cbmr.submit', 'cbmr.reopen'],
        ['survey_rounds.view', 'survey_rounds.mark', 'survey_rounds.manage'],
        ['court_reservations.view', 'court_reservations.manage', 'court_reservations.blocked_dates'],
        $reports
    );

    return [
        ROLE_CHAIRMAN => array_merge($secretary_grants, $crud('officials'), ['barangay_settings.signature']),
        ROLE_SECRETARY => $secretary_grants,
        ROLE_BHW => [
            'survey_review.view',
            'survey_review.intake',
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
        'eservice.survey'            => 'Census Survey',
    ];
}

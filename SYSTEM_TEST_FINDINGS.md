# System End-to-End Test Findings

**System:** After-Sales Service Information System (ASSIS)  
**Test date:** 28 November 2026  
**Test environment:** Isolated XAMPP application copy and fresh MariaDB database  
**Purpose:** Provide verified implementation and test findings for drafting Chapter Six.

## 1. Tools used for coding and testing

The database layer was migrated from PDO to `mysqli` in Visual Studio Code. The application was served locally by XAMPP Apache and connected to the XAMPP MariaDB service. The test environment reported Apache 2.4.58 (Win64), PHP 8.2.12, and MariaDB 10.4.32. The database server identifies itself as MariaDB, so it is described as such rather than as Oracle MySQL.

Functional testing used Chrome 150.0.7871.250 through Playwright/browser automation. The MySQL command-line client and read-only SQL queries were used to independently check records, stock balances, statuses, and invoice totals after application actions. PHP CLI was also used for environment checks; its startup emitted `Module "openssl" is already loaded`, while the tested web pages did not display PHP errors. Git was used to inspect the modified project files.

The original end-to-end run used a temporary copy at `C:\xampp\htdocs\assis-e2e-20261128-1819` and a dedicated database named `assis_e2e_20261128_1819`. The existing `assis_db` was not modified. After removing the administrator setup key, the first-run flow was re-tested against a separate fresh database, `assis_keyless_setup_20261128_1910`, using PHP's built-in server and the XAMPP MariaDB service, with `INITIAL_ADMIN_SETUP_KEY` unset. That supplemental check was not served by Apache. All test accounts and data were synthetic.

## 2. System test plan and approach

Testing covered first-run setup, authentication and role restrictions, customer and product validation, request ownership and priorities, technician specialization and workload, concurrent assignment, repair completion, inventory transactions, billing, feedback, and management reports. The plan in `RULES.md` supplied 17 test cases (T01–T17).

The approach was primarily black-box and end-to-end: users entered data through application pages, the browser submitted the forms, and the tester checked the resulting page and database state. Negative cases included invalid fields, missing CSRF tokens, mismatched ownership, unauthorized roles, over-capacity assignments, insufficient stock, duplicate submissions, and invalid feedback. Where browser-native validation would otherwise prevent a server-side boundary case, the form was altered in the browser test session to exercise the application’s server validation. SQL was used only for verification, not to create test records.

Test data included Admin (`admin`), Front Desk (`desk1`), and two Technicians (`tech1`, Refrigeration; `tech2`, Audio Visual). Customer records included Grace Wanjiku and a script-tag string used to test output escaping. The registered products were Samsung refrigerators `SN-FR-1` (active warranty through 2028-01-01) and `SN-FR-2` (no active warranty), and an LG TV `SN-TV-1` (expired warranty). Spare parts were Compressor (10 units, reorder level 5, KES 3,500), Thermostat (2 units, reorder level 5, KES 800, then 3 received), and TV Panel (1 unit, reorder level 1, KES 12,000). The repair scenario used KES 1,000 labour, two compressors, and one thermostat.

## 3. Test results

| ID | Scenario and observed result | Outcome |
|---|---|---|
| T01 | Fresh database initialization and administrator setup succeeded. After the change, with `INITIAL_ADMIN_SETUP_KEY` unset, the setup page showed no key field; first Admin registration succeeded and signed in. On an empty system, the login-to-register and register-to-login links both navigated correctly. An unauthenticated repeat attempt redirected to sign-in. A five-character password was refused. | Pass |
| T02 | Missing CSRF token created no record. SQL-like search text returned no results without an SQL error. The ID input was integer-cast rather than treated as SQL. A script-tag customer name was rendered as escaped text, not executable markup. | Pass* |
| T03 | Front Desk access to users, reports, inventory, and technician management redirected to the dashboard. Technician access to customers, billing, inventory, and reports also redirected. | Pass |
| T04 | Tech Two could not view or open the workbench for Tech One’s request; both attempts redirected with an access-denied message. | Pass |
| T05 | An administrator deactivated Tech Two while a separate Tech Two session was active. Its next protected request redirected to sign-in. The account was reactivated after the test. The sign-in page did not show a clear reason for the invalidation. | Pass, with usability note |
| T06 | Valid customer and product records were created. Duplicate phone and serial values were rejected. A request pairing another customer with the product was rejected by the server and not stored. | Pass |
| T07 | Invalid phone, future purchase date, and warranty end-before-start were rejected. The invalid email was blocked by the browser’s native email validation before submission. | Pass |
| T08 | A valid request was stored as Pending. Empty problem description and invalid priority were rejected with application messages. | Pass |
| T09 | Assigning the refrigerator request to the Audio Visual technician was refused. Assigning it to the Refrigeration technician succeeded and changed status to In Progress. | Pass |
| T10 | A fourth active job was refused when Tech One already had three. The application reported that the technician was “Busy,” rather than stating the three-job capacity limit; the database remained at three active jobs. | Pass, with message discrepancy |
| T11 | Three independent administrator sessions submitted assignments concurrently for one remaining Tech Two slot. Exactly one request was assigned; the other two remained Pending. Active jobs equaled three. Requests were launched asynchronously and awaited together; no explicit thread barrier was used. | Pass for race outcome; barrier procedure not exact |
| T12 | Completing the no-active-warranty repair deducted two compressors and one thermostat, created an invoice for KES 8,800, and marked the request Completed. Completing the active-warranty repair created a KES 0 No Charge invoice and closed its request. | Pass |
| T13 | A 99-compressor request was rejected. A second attempt using the same part in two rows (7 + 2 while 8 were in stock) was also rejected. Both transactions rolled back: no record or invoice was saved and stock stayed at 8. | Pass |
| T14 | A different technician’s completion attempt was denied. A resubmission for a completed request was also refused. SQL showed one service record and one invoice for that completed request. | Pass |
| T15 | The KES 8,800 invoice was marked Paid; its service request moved to Closed. | Pass |
| T16 | Feedback on a Pending request was refused. Rating 9 was rejected. A valid 5/5 comment was saved once; a duplicate submission was refused. | Pass |
| T17 | Dashboard, reports index, status report, inventory report, and workload report all returned HTTP 200. No PHP error text or browser console/page errors were observed. | Pass |

**\*T02 test-data note:** An early test-harness action accidentally submitted a valid customer form while attempting to target a different CSRF form, creating one extra synthetic `CSRF Probe` customer in the isolated database. The corrected missing-token test was then performed and passed. This record is confined to the test database; no production/customer database was changed.

**T01 regression-test note:** The keyless registration was posted through the application with a browser-session cookie and CSRF token. SQL confirmed exactly one Admin row in its separate test database. A second unauthenticated request to the setup page redirected to sign-in. The reciprocal links were also followed in a fresh-system browser session.

## 4. Verified system behavior and findings

The main repair transaction behaved as expected. Before repair, Compressor stock was 10 and Thermostat stock was 5. After completion, they were 8 and 4 respectively. The non-warranty invoice totaled KES 8,800 (KES 1,000 labour + KES 7,000 compressor parts + KES 800 thermostat). Marking it Paid closed the request. The active-warranty test generated a zero-balance No Charge invoice and closed its request without payment.

The insufficient-stock tests confirmed transactional rollback: rejected repairs did not leave partial parts-used records, deduct stock, create invoices, or advance request status. The concurrency test also confirmed that assignment locking prevented a fourth active job, although the user-facing refusal message emphasized the Busy state instead of explaining the workload limit. It is recommended that this message be made more explicit. The deactivation test confirmed session revocation, but the subsequent sign-in page should explain that the account is inactive.

The final isolated database contained 9 service requests, 2 service records, 2 invoices, and 1 feedback record. Invoice totals and statuses were KES 8,800 / Paid and KES 0 / No Charge. Final inventory was Compressor 8, Thermostat 4, and TV Panel 1. Tech Two had three active jobs and was marked Busy. The extra customer row described above is retained only in the test copy.

The concurrent test produced the required one-winner outcome with three separate authenticated sessions. Since the plan specified a thread barrier and this run used grouped asynchronous dispatch without a barrier, repeat this race test with a synchronized barrier before formal production sign-off.

## 5. Proposed change-over technique

A **phased change-over supported by a short parallel-validation period** is recommended for the mysqli release. First, take and verify a restorable backup of the application files and production database. Deploy the mysqli build to a staging copy and repeat the critical smoke tests using the production PHP/MySQL-compatible versions. Confirm `mysqli` is enabled, connection settings are correct, and the existing schema and records are visible.

Next, pilot the release with the administrator and a small front-desk/technician group. During the pilot, retain the previous application version for read-only reference, but designate only one version as the writer so that staff do not create divergent records. Reconcile requests, stock, and invoices at the end of the pilot. If results are correct, move the remaining users in phases. If a critical issue occurs, stop writes, restore the previous application version, and reconcile from the verified backup before resuming.

Because this change replaces the database access implementation without requiring a business-data redesign, no data conversion is expected. A direct cut-over would be faster but carries greater operational risk; a phased pilot with a clear rollback point is safer for a live after-sales workflow.

## Appendix drafting sample: mysqli connection and parameterized query

The following excerpt reflects the implementation in `config/database.php`. The connection uses strict mysqli error reporting and UTF-8. Application queries retain named parameters through the database adapter, which converts them to mysqli positional placeholders before execution.

```php
function connect_to_database(): mysqli {
    $connection = mysqli_init();
    $connection->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)DB_PORT);
    $connection->set_charset('utf8mb4');
    return $connection;
}

$stmt = $db->prepare(
    'SELECT ProductID
     FROM PRODUCT
     WHERE ProductID = :pid AND CustomerID = :cid
     LIMIT 1'
);
$stmt->execute([
    ':pid' => $productId,
    ':cid' => $customerId,
]);
$product = $stmt->fetch();
```

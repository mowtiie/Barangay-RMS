<?php
// Model of the leveled Gane and Sarson DFD set. Included by dfd.php.
$ENT = ['RES' => 'Resident', 'SEC' => 'Barangay Secretary', 'CHA' => 'Barangay Chairman', 'BHW' => 'Barangay Health Worker', 'ADM' => 'System Administrator', 'VER' => 'Document Verifier'];
$STO = [
 'D1' => 'Staff Accounts and Permissions', 'D2' => 'Audit Trail and Backup Logs', 'D3' => 'Resident Records', 'D4' => 'Household Records',
 'D5' => 'One-Time Codes', 'D6' => 'Blotter and Dispute Records', 'D7' => 'Barangay Employee Records', 'D8' => 'Document Requests',
 'D9' => 'Payment Records', 'D10' => 'Court Reservations', 'D11' => 'Census Submissions', 'D12' => 'Census Rounds and CBMR Reports',
 'D13' => 'Announcements', 'D14' => 'Barangay Settings',
];

// Level 1 processes
$L1P = [
 '1' => 'Manage Staff Accounts and Access', '2' => 'Register and Verify Residents', '3' => 'Maintain Resident and Household Records',
 '4' => 'Maintain Blotter and Employee Records', '5' => 'Process Document Requests', '6' => 'Manage Court Reservations',
 '7' => 'Conduct Census', '8' => 'Inform Residents', '9' => 'Generate Reports and Audit Trail', '10' => 'Manage Settings and Data Retention',
];

// Diagrams. pos: key => [col,row]. procs: id => name. flows: [from,to,label]
$DG = [];
$DG['37'] = ['file' => 'Fig37-DFD-Staff-Accounts-and-Access', 'level' => 2, 'parent' => '1', 'fig' => '37',
 'title' => 'Level 2 Data Flow Diagram for Managing Staff Accounts and Access',
 'procs' => ['1.1' => 'Add, Edit or Archive Staff Accounts', '1.2' => 'Set Role Permissions and E-Service Switches', '1.3' => 'Back Up or Restore the Database'],
 'pos' => ['CHA' => [0, 0], 'ADM' => [0, 1.6], '1.1' => [2, 0], '1.2' => [2, 1.5], '1.3' => [2, 3], 'D1' => [4, 0.7], 'D2' => [4, 3]],
 'flows' => [
  ['ADM', '1.1', 'Account Details'], ['1.1', 'D1', 'Account Record'], ['D1', '1.1', 'Existing Accounts'], ['1.1', 'ADM', 'Account List'], ['1.1', 'CHA', 'Account Change Notice'],
  ['ADM', '1.2', 'Permission Settings'], ['D1', '1.2', 'Current Permissions'], ['1.2', 'D1', 'Permission Records'], ['1.2', 'ADM', 'Permission Matrix'],
  ['ADM', '1.3', 'Backup or Restore Request'], ['1.3', 'ADM', 'Backup File'], ['1.3', 'D2', 'Backup Record'],
 ]];
$DG['38'] = ['file' => 'Fig38-DFD-Registration-and-Verification', 'level' => 2, 'parent' => '2', 'fig' => '38',
 'title' => 'Level 2 Data Flow Diagram for Registering and Verifying Residents',
 'procs' => ['2.1' => 'Confirm Email with Code', '2.2' => 'Submit Registration', '2.3' => 'Review Registration', '2.4' => 'Log In with One-Time Code'],
 'pos' => ['RES' => [0, 1.5], '2.1' => [2, 0], '2.2' => [2, 1.5], '2.3' => [4, 1.5], '2.4' => [2, 3], 'D5' => [4, 0], 'D3' => [4, 3], 'SEC' => [6, 1.5]],
 'flows' => [
  ['RES', '2.1', 'Email Address'], ['2.1', 'RES', 'Verification Code'], ['RES', '2.1', 'Entered Code'], ['2.1', 'D5', 'Code Record'], ['D5', '2.1', 'Stored Code'], ['2.1', '2.2', 'Confirmed Email'],
  ['RES', '2.2', 'Registration Details, Location and ID'], ['2.2', 'D3', 'Pending Registration'],
  ['D3', '2.3', 'Registration for Review'], ['2.3', 'SEC', 'Registration Details and ID'], ['SEC', '2.3', 'Approve or Reject Decision'], ['2.3', 'D3', 'Verification Result'], ['2.3', 'RES', 'Registration Decision'],
  ['RES', '2.4', 'Username and Password'], ['D3', '2.4', 'Account Details'], ['2.4', 'RES', 'One-Time Code'], ['RES', '2.4', 'Entered One-Time Code'], ['2.4', 'D5', 'Code Issued'], ['D5', '2.4', 'Code Check'], ['2.4', 'RES', 'Access to Resident Portal'],
 ]];
$DG['39'] = ['file' => 'Fig39-DFD-Resident-and-Household-Records', 'level' => 2, 'parent' => '3', 'fig' => '39',
 'title' => 'Level 2 Data Flow Diagram for Maintaining Resident and Household Records',
 'procs' => ['3.1' => 'Add or Edit Resident', '3.2' => 'Search, Filter and View Residents', '3.3' => 'Mark Deceased or Moved Out', '3.4' => 'Archive Resident', '3.5' => 'Manage Households and Members'],
 'pos' => ['SEC' => [0, 1.5], 'BHW' => [0, 4.2], '3.1' => [2, 0], '3.2' => [2, 1.3], '3.3' => [2, 2.6], '3.4' => [2, 3.9], '3.5' => [2, 5.2], 'D3' => [4, 1.3], 'D4' => [4, 5.2]],
 'flows' => [
  ['SEC', '3.1', 'Resident Details'], ['3.1', 'D3', 'Resident Record'], ['D3', '3.1', 'Existing Residents'], ['3.1', 'SEC', 'Look-alike Warning'],
  ['SEC', '3.2', 'Search Filter'], ['D3', '3.2', 'Matching Residents'], ['3.2', 'SEC', 'List of Residents'],
  ['SEC', '3.3', 'Status Details'], ['D3', '3.3', 'Resident Record'], ['3.3', 'D3', 'Status Update'],
  ['SEC', '3.4', 'Archive Request'], ['3.4', 'D3', 'Archive Mark'],
  ['SEC', '3.5', 'Household Details'], ['BHW', '3.5', 'Household and Member Entries'], ['D4', '3.5', 'Households and Members'], ['3.5', 'D4', 'Household Record'], ['3.5', 'SEC', 'Household List'], ['3.5', 'BHW', 'Household List'], ['D3', '3.5', 'Member Residents'], ['3.5', 'D3', 'Household Link'],
 ]];
$DG['40'] = ['file' => 'Fig40-DFD-Blotter-and-Employee-Records', 'level' => 2, 'parent' => '4', 'fig' => '40',
 'title' => 'Level 2 Data Flow Diagram for Maintaining Blotter and Employee Records',
 'procs' => ['4.1' => 'Add or Edit Blotter', '4.2' => 'Add or Edit Dispute', '4.3' => 'Search Blotters and Disputes', '4.4' => 'Archive Blotter or Dispute', '4.5' => 'Manage Barangay Employees'],
 'pos' => ['SEC' => [0, 1.3], 'CHA' => [0, 5.2], '4.1' => [2, 0], '4.2' => [2, 1.3], '4.3' => [2, 2.6], '4.4' => [2, 3.9], '4.5' => [2, 5.2], 'D14' => [4, 0], 'D6' => [4, 2.6], 'D7' => [4, 5.2]],
 'flows' => [
  ['SEC', '4.1', 'Blotter Details and Reason'], ['D14', '4.1', 'Blotter Reasons'], ['4.1', 'D6', 'Blotter Record'],
  ['SEC', '4.2', 'Dispute Details'], ['4.2', 'D6', 'Dispute Record'],
  ['SEC', '4.3', 'Search Filter'], ['D6', '4.3', 'Matching Records'], ['4.3', 'SEC', 'List of Records'],
  ['SEC', '4.4', 'Archive Request'], ['4.4', 'D6', 'Archive Mark'],
  ['CHA', '4.5', 'Employee Details'], ['D7', '4.5', 'Existing Employees'], ['4.5', 'D7', 'Employee Record'], ['4.5', 'CHA', 'Employee List'],
 ]];
$DG['41'] = ['file' => 'Fig41-DFD-Document-Requests', 'level' => 2, 'parent' => '5', 'fig' => '41',
 'title' => 'Level 2 Data Flow Diagram for Processing Document Requests',
 'procs' => ['5.1' => 'Request Document Online', '5.2' => 'Issue Walk-in Document', '5.3' => 'Verify Document by QR Code', '5.4' => 'Revoke Document', '5.5' => 'View Issued Documents and Revenue'],
 'pos' => ['RES' => [0, 0.3], 'SEC' => [0, 3.6], 'VER' => [0, 6.4], '5.1' => [2, 0.3], '5.2' => [2, 1.9], '5.3' => [2, 3.5], '5.4' => [2, 5.1], '5.5' => [2, 6.7],
           'D3' => [4, 0], 'D14' => [4, 0.9], 'D6' => [4, 1.8], 'D8' => [4, 3.9], 'D9' => [4, 6.4]],
 'flows' => [
  ['RES', '5.1', 'Document Request and Payment'], ['5.1', 'RES', 'Issued Document and Acknowledgement'], ['D3', '5.1', 'Resident Details'], ['D14', '5.1', 'Fees, Validity and Purposes'], ['D6', '5.1', 'Open Blotters'], ['D8', '5.1', 'Existing Requests'], ['5.1', 'D8', 'Request and Copy Records'], ['5.1', 'D9', 'Payment Record'], ['D9', '5.1', 'Payment Details'],
  ['SEC', '5.2', 'Walk-in Request Details'], ['5.2', 'SEC', 'Printed Document'], ['D3', '5.2', 'Resident Details'], ['D14', '5.2', 'Fees and Purposes'], ['D6', '5.2', 'Open Blotters'], ['5.2', 'D8', 'Request and Copy Records'], ['5.2', 'D9', 'Payment Record'],
  ['VER', '5.3', 'QR Code or Reference'], ['D8', '5.3', 'Document and Copy Details'], ['5.3', 'VER', 'Document Status'],
  ['SEC', '5.4', 'Revoke Request and Reason'], ['D8', '5.4', 'Issued Document'], ['5.4', 'D8', 'Revoked Mark'], ['5.4', 'RES', 'Revocation Notice'],
  ['SEC', '5.5', 'Search Filter'], ['D8', '5.5', 'Issued Documents'], ['D9', '5.5', 'Transactions'], ['5.5', 'SEC', 'Document and Revenue Lists'],
 ]];
$DG['42'] = ['file' => 'Fig42-DFD-Online-Document-Request', 'level' => 3, 'parent' => '5.1', 'fig' => '42',
 'title' => 'Level 3 Data Flow Diagram for Requesting a Document Online',
 'procs' => ['5.1.1' => 'Choose Document and Purpose', '5.1.2' => 'Check Blotters (Clearance Only)', '5.1.3' => 'Confirm Payment', '5.1.4' => 'Issue Document with QR Code', '5.1.5' => 'View, Print and Acknowledge'],
 'pos' => ['RES' => [0, 2], '5.1.1' => [2, 0], '5.1.2' => [4, 0], '5.1.3' => [4, 2], '5.1.4' => [4, 4], '5.1.5' => [2, 4],
           'D3' => [0, 0], 'D14' => [6, 0.7], 'D8' => [6, 3], 'D6' => [6, 0], 'D9' => [2, 2.2]],
 'flows' => [
  ['RES', '5.1.1', 'Document Request'], ['D3', '5.1.1', 'Resident Details'], ['D14', '5.1.1', 'Fees and Purposes'], ['D8', '5.1.1', 'Existing Requests'], ['5.1.1', '5.1.2', 'Request Details'],
  ['D6', '5.1.2', 'Open Blotters'], ['5.1.2', '5.1.3', 'Cleared Request'],
  ['RES', '5.1.3', 'Payment'], ['5.1.3', 'D9', 'Payment Record'], ['5.1.3', '5.1.4', 'Paid Request'],
  ['D14', '5.1.4', 'Validity and Signatory'], ['5.1.4', 'D8', 'Request and Copy Records'], ['5.1.4', '5.1.5', 'Issued Document'],
  ['D9', '5.1.5', 'Payment Details'], ['5.1.5', 'RES', 'Issued Document and Acknowledgement'],
 ]];
$DG['43'] = ['file' => 'Fig43-DFD-Walk-In-Document', 'level' => 3, 'parent' => '5.2', 'fig' => '43',
 'title' => 'Level 3 Data Flow Diagram for Issuing a Walk-in Document',
 'procs' => ['5.2.1' => 'Enter Request Details', '5.2.2' => 'Check Blotters (Clearance Only)', '5.2.3' => 'Record Amount Collected', '5.2.4' => 'Issue and Print Document'],
 'pos' => ['SEC' => [0, 1.5], '5.2.1' => [2, 0], '5.2.2' => [4, 0], '5.2.3' => [4, 2], '5.2.4' => [2, 3], 'D3' => [0, 0], 'D14' => [0, 3], 'D6' => [6, 0], 'D9' => [6, 2], 'D8' => [6, 3.7]],
 'flows' => [
  ['SEC', '5.2.1', 'Walk-in Request Details'], ['D3', '5.2.1', 'Resident Details'], ['D14', '5.2.1', 'Fees and Purposes'], ['5.2.1', '5.2.2', 'Request Details'],
  ['D6', '5.2.2', 'Open Blotters'], ['SEC', '5.2.2', 'Confirmation of Different Person'], ['5.2.2', '5.2.3', 'Cleared Request'],
  ['SEC', '5.2.3', 'Amount Collected'], ['5.2.3', 'D9', 'Payment Record'], ['5.2.3', '5.2.4', 'Paid Request'],
  ['5.2.4', 'D8', 'Request and Copy Records'], ['5.2.4', 'SEC', 'Printed Document'],
 ]];
$DG['44'] = ['file' => 'Fig44-DFD-Court-Reservation', 'level' => 2, 'parent' => '6', 'fig' => '44',
 'title' => 'Level 2 Data Flow Diagram for Managing Court Reservations',
 'procs' => ['6.1' => 'View Court Calendar', '6.2' => 'Book and Pay for Reservation', '6.3' => 'Reschedule or Cancel Reservation', '6.4' => 'Record Refund', '6.5' => 'Close Court Dates'],
 'pos' => ['RES' => [0, 0.8], 'SEC' => [0, 4], '6.1' => [2, 0], '6.2' => [2, 1.5], '6.3' => [2, 3], '6.4' => [2, 4.5], '6.5' => [2, 6], 'D14' => [4, 0.3], 'D10' => [4, 3], 'D9' => [4, 1.6]],
 'flows' => [
  ['RES', '6.1', 'Preferred Date'], ['D10', '6.1', 'Reservations and Closed Dates'], ['6.1', 'RES', 'Available Dates'],
  ['RES', '6.2', 'Reservation Request and Payment'], ['D14', '6.2', 'Court Hours and Fee'], ['D10', '6.2', 'Booked Dates'], ['6.2', 'D10', 'Confirmed Reservation'], ['6.2', 'D9', 'Payment Record'], ['6.2', 'RES', 'Confirmation and Acknowledgement'],
  ['SEC', '6.3', 'Change or Cancellation'], ['D10', '6.3', 'Reservation Record'], ['6.3', 'D10', 'Updated Reservation'], ['6.3', 'RES', 'Change Notice'],
  ['SEC', '6.4', 'Refund Details'], ['D10', '6.4', 'Cancelled Reservation'], ['6.4', 'D10', 'Refund Record'],
  ['SEC', '6.5', 'Dates to Close'], ['6.5', 'D10', 'Closed Dates'],
 ]];
$DG['45'] = ['file' => 'Fig45-DFD-Census', 'level' => 2, 'parent' => '7', 'fig' => '45',
 'title' => 'Level 2 Data Flow Diagram for Conducting the Census',
 'procs' => ['7.1' => 'Submit Census Entry', '7.2' => 'Review Census Entries', '7.3' => 'Run Census Round and Field Work', '7.4' => 'Assign Sitio Health Workers'],
 'pos' => ['RES' => [0, 0], 'BHW' => [0, 2.2], 'SEC' => [0, 1.6], 'CHA' => [0, 4.4], '7.1' => [2, 0], '7.2' => [2, 1.6], '7.3' => [2, 3.2], '7.4' => [2, 4.8],
           'D3' => [4, 0], 'D11' => [4, 1.4], 'D4' => [4, 2.8], 'D12' => [4, 3.9], 'D14' => [4, 4.8], 'D1' => [4, 5.8]],
 'flows' => [
  ['RES', '7.1', 'Census Answers'], ['BHW', '7.1', 'Census Entries'], ['D3', '7.1', 'Matching Residents'], ['D4', '7.1', 'Household List'], ['7.1', 'D11', 'Pending or Held Entries'], ['7.1', 'RES', 'Submission Status'], ['7.1', 'BHW', 'Entry Status'],
  ['SEC', '7.2', 'Review Decisions'], ['D11', '7.2', 'Pending Entries and Duplicates'], ['D3', '7.2', 'Existing Resident'], ['7.2', 'SEC', 'Side-by-side Comparison'], ['7.2', 'D3', 'Verified Resident'], ['7.2', 'D11', 'Decision Result'], ['7.2', 'RES', 'Rejection Reason'],
  ['CHA', '7.3', 'Round Schedule and Closing'], ['BHW', '7.3', 'Household Visit Entries'], ['D4', '7.3', 'Households and Facilities'], ['7.3', 'D4', 'Facility Updates'], ['7.3', 'D11', 'Pending Member Changes'], ['D12', '7.3', 'Round Records'], ['7.3', 'D12', 'Counted Households and Totals'], ['7.3', 'BHW', 'Households to Visit'], ['7.3', 'CHA', 'Round Progress and Totals'],
  ['CHA', '7.4', 'Head BHW Choice'], ['BHW', '7.4', 'Sitio Assignment'], ['D1', '7.4', 'Health Worker Accounts'], ['7.4', 'D1', 'Head BHW Flag'], ['D14', '7.4', 'Sitio List'], ['7.4', 'D14', 'Sitio Assignment Record'], ['7.4', 'BHW', 'Assigned Sitios'],
 ]];
$DG['46'] = ['file' => 'Fig46-DFD-Census-Submission', 'level' => 3, 'parent' => '7.1', 'fig' => '46',
 'title' => 'Level 3 Data Flow Diagram for Submitting a Census Entry',
 'procs' => ['7.1.1' => 'Fill in Census Entry', '7.1.2' => 'Validate and Check for Duplicates', '7.1.3' => 'Save to Review Queue or Hold', '7.1.4' => 'Report Status'],
 'pos' => ['RES' => [0, 0], 'BHW' => [0, 2], '7.1.1' => [2, 1], '7.1.2' => [4, 1], '7.1.3' => [6, 1], '7.1.4' => [4, 3.2], 'D4' => [2, 3.2], 'D3' => [4, -0.9], 'D11' => [6, 3.2]],
 'flows' => [
  ['RES', '7.1.1', 'Census Answers'], ['BHW', '7.1.1', 'Census Entries'], ['D4', '7.1.1', 'Household List'], ['7.1.1', '7.1.2', 'Entered Answers'],
  ['D3', '7.1.2', 'Matching Residents'], ['7.1.2', '7.1.3', 'Checked Entry'],
  ['7.1.3', 'D11', 'Pending or Held Entries'], ['7.1.3', '7.1.4', 'Saved Entry Status'],
  ['7.1.4', 'RES', 'Submission Status'], ['7.1.4', 'BHW', 'Entry Status'],
 ]];
$DG['47'] = ['file' => 'Fig47-DFD-Census-Round-and-Field-Work', 'level' => 3, 'parent' => '7.3', 'fig' => '47',
 'title' => 'Level 3 Data Flow Diagram for Running a Census Round and Field Work',
 'procs' => ['7.3.1' => 'Schedule Round', '7.3.2' => 'Visit Household (Field Work)', '7.3.3' => 'Mark Household Counted', '7.3.4' => 'Close Round'],
 'pos' => ['CHA' => [0, 0], 'BHW' => [0, 2.4], '7.3.1' => [2, 0], '7.3.2' => [2, 2], '7.3.3' => [4, 2], '7.3.4' => [4, 4.2], 'D12' => [6, 0], 'D4' => [0, 4.2], 'D11' => [2, 4.2]],
 'flows' => [
  ['CHA', '7.3.1', 'Round Schedule'], ['7.3.1', 'D12', 'Round Record'],
  ['D12', '7.3.2', 'Open Round'], ['D4', '7.3.2', 'Households and Facilities'], ['BHW', '7.3.2', 'Household Visit Entries'], ['7.3.2', 'D4', 'Facility Updates'], ['7.3.2', 'D11', 'Pending Member Changes'], ['7.3.2', 'BHW', 'Households to Visit'], ['7.3.2', '7.3.3', 'Visited Household'],
  ['BHW', '7.3.3', 'Counted Confirmation'], ['7.3.3', 'D12', 'Counted Households'],
  ['CHA', '7.3.4', 'Closing Request'], ['D12', '7.3.4', 'Round Progress'], ['7.3.4', 'D12', 'Frozen Totals'], ['7.3.4', 'CHA', 'Round Progress and Totals'],
 ]];
$DG['48'] = ['file' => 'Fig48-DFD-Announcements-and-Chatbot', 'level' => 2, 'parent' => '8', 'fig' => '48',
 'title' => 'Level 2 Data Flow Diagram for Informing Residents',
 'procs' => ['8.1' => 'Compose Announcement', '8.2' => 'Choose Alert Channels', '8.3' => 'Publish and Notify Residents', '8.4' => 'Browse Announcements', '8.5' => 'Answer Questions (Chatbot)'],
 'pos' => ['SEC' => [0, 0.8], 'RES' => [6, 3.2], '8.1' => [2, 0], '8.2' => [2, 1.6], '8.3' => [4, 1.6], '8.4' => [2, 3.2], '8.5' => [2, 4.8], 'D13' => [4, 0], 'D3' => [6, 1.6], 'D14' => [4, 4.8]],
 'flows' => [
  ['SEC', '8.1', 'Announcement Details'], ['D13', '8.1', 'Existing Announcements'], ['8.1', '8.2', 'Announcement Draft'],
  ['SEC', '8.2', 'Selected Channels'], ['8.2', '8.3', 'Announcement and Channels'],
  ['D3', '8.3', 'Resident Alert Choices'], ['8.3', 'D13', 'Posted Announcement'], ['8.3', 'RES', 'Announcement Alerts'],
  ['RES', '8.4', 'Browse Request'], ['D13', '8.4', 'Posted Announcements'], ['8.4', 'RES', 'Announcements'],
  ['RES', '8.5', 'Question'], ['D14', '8.5', 'Contact Details'], ['8.5', 'RES', 'Answer and Links'],
 ]];
$DG['49'] = ['file' => 'Fig49-DFD-Reports-and-Audit-Trail', 'level' => 2, 'parent' => '9', 'fig' => '49',
 'title' => 'Level 2 Data Flow Diagram for Generating Reports and the Audit Trail',
 'procs' => ['9.1' => 'Select Report and Filters', '9.2' => 'Generate Report', '9.3' => 'Export or Print Report', '9.4' => 'Read Audit Trail', '9.5' => 'Prepare Quarterly CBMR'],
 'pos' => ['SEC' => [0, 0], 'BHW' => [0, 1.8], '9.1' => [2, 0.9], '9.2' => [4, 0.9], '9.3' => [6, 0.9], 'D3' => [4, -0.9], 'D4' => [2, -0.9], 'D6' => [6, -0.9], 'CHA' => [0, 4], 'ADM' => [0, 5.6], '9.4' => [4, 4.8], 'D2' => [6, 4.8],
           '9.5' => [4, 8], 'D3@9.5' => [4, 6.5], 'D4@9.5' => [2, 6.5], 'D12' => [6, 8], 'BHW@9.5' => [0, 8], 'SEC@9.5' => [0, 9.6]],
 'flows' => [
  ['SEC', '9.1', 'Report Type and Filters'], ['BHW', '9.1', 'Report Type and Filters'], ['9.1', '9.2', 'Report Request'],
  ['D3', '9.2', 'Resident Data'], ['D4', '9.2', 'Household Data'], ['D6', '9.2', 'Blotter Data'], ['9.2', '9.3', 'Report'],
  ['9.3', 'SEC', 'Printed or Exported Report'], ['9.3', 'BHW', 'Printed or Exported Report'], ['9.3', 'D2', 'Export Record'],
  ['CHA', '9.4', 'Audit Filters'], ['ADM', '9.4', 'Audit Filters'], ['D2', '9.4', 'Audit Entries'], ['9.4', 'CHA', 'Audit Trail Report'], ['9.4', 'ADM', 'Audit Trail Report'],
  ['BHW@9.5', '9.5', 'Typed Totals'], ['SEC@9.5', '9.5', 'Reopen Request and Reason'], ['D3@9.5', '9.5', 'Resident Counts'], ['D4@9.5', '9.5', 'Household Counts'], ['D12', '9.5', 'Report Draft'], ['9.5', 'D12', 'CBMR Report'], ['9.5', 'SEC@9.5', 'CBMR Report'],
 ]];
$DG['49a'] = ['file' => 'Fig49a-DFD-Settings-and-Data-Retention', 'level' => 2, 'parent' => '10', 'fig' => '49a',
 'title' => 'Level 2 Data Flow Diagram for Managing Settings and Data Retention',
 'procs' => ['10.1' => 'Set Fees and Validity', '10.2' => 'Edit Barangay Information and Lists', '10.3' => 'Set Data Retention Periods', '10.4' => 'Erase Expired Personal Data'],
 'pos' => ['CHA' => [0, 1.2], 'SEC' => [0, 3.2], '10.1' => [2, 0], '10.2' => [2, 1.7], '10.3' => [2, 3.4], '10.4' => [2, 5.6], 'D14' => [4, 1.7],
           'D8' => [4, 4.6], 'D3' => [4, 5.4], 'D11' => [4, 6.2], 'D10' => [4, 7], 'D2' => [4, 7.8]],
 'flows' => [
  ['CHA', '10.1', 'Fees and Validity'], ['D14', '10.1', 'Current Settings'], ['10.1', 'D14', 'Fee and Validity Settings'],
  ['SEC', '10.2', 'Barangay Information and Lists'], ['CHA', '10.2', 'Punong Barangay Name and Signature'], ['D14', '10.2', 'Current Lists'], ['10.2', 'D14', 'Settings Record'],
  ['CHA', '10.3', 'New Retention Periods'], ['CHA', '10.3', 'Confirmation'], ['D14', '10.3', 'Current Periods'], ['10.3', 'CHA', 'Preview of Records to Erase'], ['10.3', 'D14', 'Retention Periods'],
  ['D14', '10.4', 'Retention Periods'], ['D8', '10.4', 'Expired Requests'], ['D3', '10.4', 'Expired Registration Data'], ['D11', '10.4', 'Reviewed Entries'], ['D10', '10.4', 'Unpaid Reservations'],
  ['10.4', 'D8', 'Erased Details'], ['10.4', 'D3', 'Erased Details'], ['10.4', 'D11', 'Deleted Entries'], ['10.4', 'D10', 'Deleted Reservations'], ['10.4', 'D2', 'Erasure Record'],
 ]];

// Level 2 owners of each level-1 process (for deriving Level 1 and Level 0)
$CHILD = ['1' => '37', '2' => '38', '3' => '39', '4' => '40', '5' => '41', '6' => '44', '7' => '45', '8' => '48', '9' => '49', '10' => '49a'];
// Level 3 diagrams explode these level-2 processes
$EXPLODE = ['5.1' => '42', '5.2' => '43', '7.1' => '46', '7.3' => '47'];

// Labels for the derived Level 1 flows: "process|endpoint|dir" (dir: i = into the process, o = out of it)
$L1LBL = [];
// Labels for the derived context flows: "entity|dir"
$L0LBL = [];
if (is_file(__DIR__ . '/dfd_labels.php')) require __DIR__ . '/dfd_labels.php';

// Level 2 diagrams drawn on more than one sheet: fig => [suffix => [file, part, procs, pos]]. The full $DG entry above stays the source for the checks.
$SPLIT = [
 '41' => [
  'A' => ['file' => 'Fig41A-DFD-Document-Requests-Issuing', 'part' => 'Issuing Documents Online and Walk-in', 'procs' => ['5.1', '5.2'],
   'pos' => ['RES' => [0, 0.3], 'SEC' => [0, 2.4], '5.1' => [2, 0.3], '5.2' => [2, 2.4], 'D3' => [4, 0], 'D14' => [4, 0.9], 'D6' => [4, 1.8], 'D8' => [4, 2.7], 'D9' => [4, 3.6]]],
  'B' => ['file' => 'Fig41B-DFD-Document-Requests-After-Issuance', 'part' => 'Verifying, Revoking and Listing Documents', 'procs' => ['5.3', '5.4', '5.5'],
   'pos' => ['VER' => [0, 0], 'RES' => [0, 1.8], 'SEC' => [0, 3.6], '5.3' => [2, 0], '5.4' => [2, 1.8], '5.5' => [2, 3.6], 'D8' => [4, 0.9], 'D9' => [4, 3.6]]],
 ],
 '45' => [
  'A' => ['file' => 'Fig45A-DFD-Census-Entries-and-Review', 'part' => 'Census Entries and Review', 'procs' => ['7.1', '7.2'],
   'pos' => ['BHW' => [0, 0], 'RES' => [0, 1.7], 'SEC' => [0, 3.4], '7.1' => [2, 0.8], '7.2' => [2, 2.7], 'D4' => [4, -0.3], 'D3' => [4, 0.8], 'D11' => [4, 1.9]]],
  'B' => ['file' => 'Fig45B-DFD-Census-Round-and-Sitio-Assignment', 'part' => 'Census Round, Field Work and Sitio Assignment', 'procs' => ['7.3', '7.4'],
   'pos' => ['CHA' => [0, 1.0], 'BHW' => [0, 2.6], '7.3' => [2, 0.8], '7.4' => [2, 2.8], 'D12' => [4, 0], 'D4' => [4, 0.8], 'D11' => [4, 1.6], 'D1' => [4, 2.6], 'D14' => [4, 3.4]]],
 ],
 '49' => [
  'A' => ['file' => 'Fig49A-DFD-Reports', 'part' => 'Operational Reports', 'procs' => ['9.1', '9.2', '9.3'],
   'pos' => ['SEC' => [0, 0], 'BHW' => [0, 1.8], '9.1' => [2, 0.9], '9.2' => [4, 0.9], '9.3' => [6, 0.9], 'D3' => [4, -0.9], 'D4' => [2, -0.9], 'D6' => [6, -0.9], 'D2' => [6, 2.7]]],
  'B' => ['file' => 'Fig49B-DFD-Audit-Trail', 'part' => 'Audit Trail', 'procs' => ['9.4'],
   'pos' => ['CHA' => [0, 0], 'ADM' => [0, 1.8], '9.4' => [2, 0.9], 'D2' => [4, 0.9]]],
  'C' => ['file' => 'Fig49C-DFD-CBMR', 'part' => 'Quarterly CBMR', 'procs' => ['9.5'],
   'pos' => ['D4@9.5' => [1, 0], 'D3@9.5' => [3, 0], 'BHW@9.5' => [0, 1.5], 'SEC@9.5' => [0, 3], '9.5' => [2, 1.5], 'D12' => [4, 1.5]]],
 ],
 '49a' => [
  'A' => ['file' => 'Fig49aA-DFD-Settings', 'part' => 'Fees, Information and Retention Periods', 'procs' => ['10.1', '10.2', '10.3'],
   'pos' => ['CHA' => [0, 1.2], 'SEC' => [0, 3.2], '10.1' => [2, 0], '10.2' => [2, 1.7], '10.3' => [2, 3.4], 'D14' => [4, 1.7]]],
  'B' => ['file' => 'Fig49aB-DFD-Data-Retention-Erasure', 'part' => 'Erasing Expired Personal Data', 'procs' => ['10.4'],
   'pos' => ['10.4' => [2, 2.1], 'D14' => [4, 0.3], 'D8' => [4, 1.2], 'D3' => [4, 2.1], 'D11' => [4, 3.0], 'D10' => [4, 3.9], 'D2' => [4, 4.8]]],
 ],
];

<?php
// Stands in for the ACS web service. Run it with: php -S 127.0.0.1:9099 stub.php
// It appends every request to the file in ACS_STUB_LOG. Some recipient names ask for a failure: see below.
$request = json_decode((string)file_get_contents('php://input'), true);
$input = $request['ACSInputParameters'] ?? [];

if ($log = getenv('ACS_STUB_LOG')) {
	file_put_contents($log, json_encode(['time' => microtime(true), 'key' => $_SERVER['HTTP_ACSAPIKEY'] ?? ''] + (array)$request, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
}

function answer(array $output, string $error = ''): never {
	header('Content-Type: application/json');
	exit(json_encode(['ACSExecution_HasError' => $error !== '', 'ACSExecutionErrorMessage' => $error, 'ACSOutputResponce' => $output]));
}

if (($_SERVER['HTTP_ACSAPIKEY'] ?? '') !== 'stub-key') {
	http_response_code(401);
	exit;
}

if (($input['Company_ID'] ?? '') !== 'demo' || ($input['Company_Password'] ?? '') !== 'p&ss"word') {
	answer([], 'Wrong credentials');
}

$pdf = base64_encode("%PDF-1.4\n% stub\n%%EOF\n");

switch ($request['ACSAlias'] ?? '') {
	case 'ACS_Create_Voucher':
		switch ($input['Recipient_Name']) {
			case 'FAIL 500':
				http_response_code(500);
				exit;
			case 'FAIL ROW':
				answer(['ACSValueOutput' => [['Voucher_No' => null, 'Error_Message' => 'Wrong postcode']]]);
			case 'FAIL HTML':
				answer([], '<img src=x onerror=alert(1)>');
		}

		answer(['ACSValueOutput' => [['Voucher_No' => ' ' . random_int(7000000000, 7999999999) . ' ', 'Error_Message' => '']]]);
	case 'ACS_Print_Voucher':
		answer(['ACSValueOutput' => [['ACSObjectOutput' => $pdf]]]);
	case 'ACS_Issue_Pickup_List':
		answer(['ACSValueOutput' => [['PickupList_No' => '5550001', 'Unprinted_Found' => 1, 'Error_Message' => '']]]);
	case 'ACS_Get_Pickup_Lists':
		answer(['ACSTableOutput' => ['Table_Data' => [['PickupList_No' => '5550001', 'Pickup_List_DateTime' => $input['Pickup_Date'] . 'T14:30:00', 'User_ID' => 'demo', 'List_Vouchers_Count' => 3]]]]);
	case 'ACS_Print_Pickup_List':
		answer(['ACSValueOutput' => [['ACSObjectOutput' => ['PDFData' => $pdf, 'Mass_Voucher_No' => $input['Mass_Number']]]]]);
}

answer([], 'Unknown alias');

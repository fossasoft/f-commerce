<?php
namespace Fcommerce\System\Library\Extension\AcsCourier;
/**
 * Class AcsClient
 *
 * Talks to the ACS REST web service. It knows nothing about the shop.
 *
 * @package Fcommerce\System\Library\Extension\AcsCourier
 */
class AcsClient {
	// ACS uses one address for live and test. The credentials decide which it is.
	public const URL = 'https://webservices.acscourier.net/ACSRestServices/api/ACSAutoRest';

	public const PRINT_THERMAL = 1;
	public const PRINT_A4 = 2;

	/**
	 * Constructor
	 *
	 * @param array<string, string> $credentials company_id, company_password, user_id, user_password, api_key, billing_code
	 * @param string                $url
	 * @param string                $lock_file   file that spaces the requests of all users, empty for no waiting
	 * @param int                   $interval    seconds between two requests
	 */
	public function __construct(#[\SensitiveParameter] private array $credentials, private string $url = self::URL, private string $lock_file = '', private int $interval = 4) {
	}

	/**
	 * Create a voucher
	 *
	 * @param array<string, mixed> $shipment
	 *
	 * @throws AcsException
	 *
	 * @return array<int, string> voucher numbers
	 */
	public function createVoucher(array $shipment): array {
		$cod = (float)($shipment['cod_amount'] ?? 0);

		$output = $this->call('ACS_Create_Voucher', [
			'Pickup_Date'                    => $shipment['pickup_date'],
			'Sender'                         => $shipment['sender'],
			'Recipient_Name'                 => $shipment['name'],
			'Recipient_Address'              => $shipment['address'],
			'Recipient_Address_Number'       => $this->text($shipment, 'address_number'),
			'Recipient_Zipcode'              => $shipment['zipcode'],
			'Recipient_Region'               => $shipment['region'],
			'Recipient_Phone'                => $shipment['phone'],
			'Recipient_Cell_Phone'           => $this->text($shipment, 'cell_phone') ?? $shipment['phone'],
			'Recipient_Floor'                => $this->text($shipment, 'floor'),
			'Recipient_Company_Name'         => $this->text($shipment, 'company'),
			'Recipient_Country'              => $shipment['country'],
			'Acs_Station_Destination'        => null,
			'Acs_Station_Branch_Destination' => 0,
			'Billing_Code'                   => $this->credentials['billing_code'],
			'Charge_Type'                    => 2, // The sender pays for the delivery
			'Cost_Center_Code'               => null,
			'Item_Quantity'                  => (int)$shipment['quantity'],
			'Weight'                         => (float)$shipment['weight'],
			'Dimension_X_In_Cm'              => $this->number($shipment, 'length'),
			'Dimension_Y_in_Cm'              => $this->number($shipment, 'width'),
			'Dimension_Z_in_Cm'              => $this->number($shipment, 'height'),
			'Cod_Ammount'                    => $cod > 0 ? $cod : null, // Spelled like this by ACS
			'Cod_Payment_Way'                => 0, // Cash
			'Acs_Delivery_Products'          => $cod > 0 ? 'COD' : null,
			'Insurance_Ammount'              => $this->number($shipment, 'insurance'),
			'Delivery_Notes'                 => (string)$this->text($shipment, 'notes'),
			'Appointment_Until_Time'         => null,
			'Recipient_Email'                => $this->text($shipment, 'email'),
			'Reference_Key1'                 => (string)$this->text($shipment, 'reference'),
			'Reference_Key2'                 => null,
			'With_Return_Voucher'            => null,
			'Content_Type_ID'                => null,
			'Language'                       => null
		]);

		$vouchers = [];
		$errors = [];

		foreach ((array)($output['ACSValueOutput'] ?? []) as $row) {
			$voucher_no = trim((string)($row['Voucher_No'] ?? ''));

			if ($voucher_no !== '') {
				$vouchers[] = $voucher_no;
			} elseif (trim((string)($row['Error_Message'] ?? '')) !== '') {
				$errors[] = trim((string)$row['Error_Message']);
			}
		}

		if (!$vouchers) {
			// No number and no reason: ACS may have made it
			throw new AcsException($errors ? implode('; ', $errors) : 'ACS returned no voucher number.', !$errors);
		}

		return $vouchers;
	}

	/**
	 * Get the label of a voucher
	 *
	 * @param string $voucher_no
	 * @param int    $print_type
	 *
	 * @throws AcsException
	 *
	 * @return string PDF
	 */
	public function printVoucher(string $voucher_no, int $print_type = self::PRINT_THERMAL): string {
		$output = $this->call('ACS_Print_Voucher', [
			'Language'       => 'GR',
			'Voucher_No'     => $voucher_no,
			'Print_Type'     => $print_type == self::PRINT_A4 ? self::PRINT_A4 : self::PRINT_THERMAL,
			'Start_Position' => 1
		]);

		return $this->pdf($output['ACSValueOutput'][0]['ACSObjectOutput'] ?? null);
	}

	/**
	 * Issue the pickup list of a day: closes the vouchers that are not on a list yet
	 *
	 * @param string $date YYYY-MM-DD
	 *
	 * @throws AcsException
	 *
	 * @return array{number: string, unprinted: int}
	 */
	public function issuePickupList(string $date): array {
		$output = $this->call('ACS_Issue_Pickup_List', [
			'Language'    => 'GR',
			'Pickup_Date' => $date,
			'MyData'      => null
		]);

		$row = (array)($output['ACSValueOutput'][0] ?? []);
		$error = trim((string)($row['Error_Message'] ?? ''));
		$number = trim((string)($row['PickupList_No'] ?? ''));

		if ($error !== '' || $number === '') {
			throw new AcsException($error !== '' ? $error : 'ACS returned no pickup list number.', $error === '');
		}

		return ['number' => $number, 'unprinted' => (int)($row['Unprinted_Found'] ?? 0)];
	}

	/**
	 * Get the pickup lists of a day
	 *
	 * @param string $date YYYY-MM-DD
	 *
	 * @throws AcsException
	 *
	 * @return array<int, array{number: string, date: string, user: string, vouchers: int}>
	 */
	public function getPickupLists(string $date): array {
		$output = $this->call('ACS_Get_Pickup_Lists', [
			'Language'    => 'EN',
			'Pickup_Date' => $date
		]);

		$lists = [];

		foreach ((array)($output['ACSTableOutput']['Table_Data'] ?? []) as $row) {
			$lists[] = [
				'number'   => trim((string)($row['PickupList_No'] ?? '')),
				'date'     => (string)($row['Pickup_List_DateTime'] ?? ''),
				'user'     => (string)($row['User_ID'] ?? ''),
				'vouchers' => (int)($row['List_Vouchers_Count'] ?? 0)
			];
		}

		return $lists;
	}

	/**
	 * Get a pickup list to print
	 *
	 * @param string $number
	 * @param string $date   YYYY-MM-DD
	 *
	 * @throws AcsException
	 *
	 * @return string PDF
	 */
	public function printPickupList(string $number, string $date): string {
		$output = $this->call('ACS_Print_Pickup_List', [
			'Language'    => 'GR',
			'Mass_Number' => $number,
			'Pickup_Date' => $date
		]);

		return $this->pdf($output['ACSValueOutput'][0]['ACSObjectOutput']['PDFData'] ?? null);
	}

	/**
	 * Call
	 *
	 * @param string               $alias
	 * @param array<string, mixed> $parameters
	 *
	 * @throws AcsException
	 *
	 * @return array<string, mixed>
	 */
	private function call(string $alias, array $parameters): array {
		$body = json_encode([
			'ACSAlias'           => $alias,
			'ACSInputParameters' => [
				'Company_ID'       => $this->credentials['company_id'],
				'Company_Password' => $this->credentials['company_password'],
				'User_ID'          => $this->credentials['user_id'],
				'User_Password'    => $this->credentials['user_password']
			] + $parameters
		], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);

		$lock = $this->wait();

		$curl = curl_init($this->url);

		curl_setopt_array($curl, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $body,
			CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json', 'ACSApiKey: ' . $this->credentials['api_key']],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 15,
			CURLOPT_TIMEOUT        => 60,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_FOLLOWLOCATION => false
		]);

		$response = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
		$errno = curl_errno($curl);
		$error = curl_error($curl);

		if ($lock) {
			ftruncate($lock, 0);
			rewind($lock);
			fwrite($lock, (string)microtime(true));
			fclose($lock);
		}

		if ($errno) {
			// These fail before anything is sent
			$before = [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR, CURLE_SSL_CACERT];

			throw new AcsException('Could not reach ACS: ' . $error, !in_array($errno, $before));
		}

		if ($status != 200) {
			throw new AcsException(in_array($status, [401, 403]) ? 'ACS refused the API key (HTTP ' . $status . ').' : 'ACS answered with HTTP ' . $status . '.', $status >= 500);
		}

		$json = json_decode((string)$response, true);

		if (!is_array($json)) {
			throw new AcsException('ACS sent an answer that is not JSON.', true);
		}

		if (!empty($json['ACSExecution_HasError'])) {
			throw new AcsException(trim((string)($json['ACSExecutionErrorMessage'] ?? '')) ?: 'ACS reported an error without a message.');
		}

		// Spelled like this by ACS
		return (array)($json['ACSOutputResponce'] ?? []);
	}

	/**
	 * Wait until the interval since the last request has passed, holding the lock so requests go one by one
	 *
	 * @return resource|null
	 */
	private function wait() {
		if ($this->lock_file === '') {
			return null;
		}

		$lock = @fopen($this->lock_file, 'c+');

		if (!$lock || !flock($lock, LOCK_EX)) {
			// Without a lock, still keep the distance
			sleep($this->interval);

			return null;
		}

		$left = (float)stream_get_contents($lock) + $this->interval - microtime(true);

		if ($left > 0) {
			usleep((int)(min($left, $this->interval) * 1000000));
		}

		return $lock;
	}

	/**
	 * Pdf
	 *
	 * @param mixed $data
	 *
	 * @throws AcsException
	 *
	 * @return string
	 */
	private function pdf(mixed $data): string {
		$pdf = is_string($data) ? base64_decode($data, true) : false;

		if ($pdf === false || !str_starts_with($pdf, '%PDF')) {
			throw new AcsException('ACS returned no PDF.');
		}

		return $pdf;
	}

	/**
	 * Text
	 *
	 * @param array<string, mixed> $data
	 * @param string               $key
	 *
	 * @return string|null
	 */
	private function text(array $data, string $key): ?string {
		$value = trim((string)($data[$key] ?? ''));

		return $value !== '' ? $value : null;
	}

	/**
	 * Number
	 *
	 * @param array<string, mixed> $data
	 * @param string               $key
	 *
	 * @return float|null
	 */
	private function number(array $data, string $key): ?float {
		$value = (float)($data[$key] ?? 0);

		return $value > 0 ? $value : null;
	}
}

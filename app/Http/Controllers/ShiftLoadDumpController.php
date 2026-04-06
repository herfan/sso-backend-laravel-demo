<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ShiftLoadDumpController extends Controller
{
    /**
     * Get Shift Load Dump data using direct sqlsrv driver.
     * (Bypasses PDO_SQLSRV which forcefully appends port and breaks named instance resolution)
     */
    public function index(Request $request)
    {
        $startDate = $request->query('startDate');
        $endDate   = $request->query('endDate');

        $server = env('DB_HOST', '');           // e.g. 203.80.13.234\SQL2019
        $connectionInfo = [
            'UID'                    => env('DB_USERNAME', ''),
            'PWD'                    => env('DB_PASSWORD', ''),
            'Database'               => env('DB_DATABASE', ''),
            'LoginTimeout'           => 15,
            'CharacterSet'           => 'UTF-8',
            'Encrypt'                => (env('DB_ENCRYPT', 'true') === 'true'),
            'TrustServerCertificate' => (env('DB_TRUST_SERVER_CERTIFICATE', 'true') === 'true'),
        ];

        $conn = sqlsrv_connect($server, $connectionInfo);

        if (!$conn) {
            $errors = sqlsrv_errors();
            $msg = collect($errors)->map(fn($e) => "[{$e['code']}] {$e['message']}")->implode('; ');
            return response()->json(['message' => 'DB Connection failed: ' . $msg], 500);
        }

        try {
            // Build parameterized query to match Node.js behavior
            $sql = "SELECT TOP 20
                        tsd.dtTimeFull,
                        eqT.strName as Truck,
                        eqS.strName as Shovel,
                        tsd.flMaterialTonnage as MaterialTonnage,
                        tsd.flMaterialVolume as MaterialVolume
                    FROM tabShiftLoads_dump tsd
                    LEFT JOIN tabEquipment eqT ON tsd.TruckID  = eqT.EquipmentID
                    LEFT JOIN tabEquipment eqS ON tsd.ShovelID = eqS.EquipmentID
                    WHERE 1=1";

            $params = [];

            if ($startDate) {
                $sql .= " AND tsd.dtTimeFull >= ?";
                $params[] = [$startDate];
            }

            if ($endDate) {
                $sql .= " AND tsd.dtTimeFull <= ?";
                $params[] = [$endDate];
            }

            $sql .= " ORDER BY tsd.dtTimeFull DESC";

            $stmt = empty($params)
                ? sqlsrv_query($conn, $sql)
                : sqlsrv_query($conn, $sql, $params);

            if (!$stmt) {
                $errors = sqlsrv_errors();
                $msg = collect($errors)->map(fn($e) => "[{$e['code']}] {$e['message']}")->implode('; ');
                sqlsrv_close($conn);
                return response()->json(['message' => 'Query failed: ' . $msg], 500);
            }

            $data = [];
            while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                // Convert DateTime objects to ISO string (match Node.js mssql behavior)
                if ($row['dtTimeFull'] instanceof \DateTime) {
                    $row['dtTimeFull'] = $row['dtTimeFull']->format('Y-m-d\TH:i:s.v\Z');
                }
                $data[] = $row;
            }

            sqlsrv_free_stmt($stmt);
            sqlsrv_close($conn);

            return response()->json($data);

        } catch (\Exception $e) {
            sqlsrv_close($conn);
            return response()->json(['message' => 'Error: ' . $e->getMessage()], 500);
        }
    }
}

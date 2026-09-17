<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class SampleReports extends BaseConfig
{
    public array $templates = [
        [
            'seed_uuid'     => 'a7b096e0-1d12-4975-b874-ac28a841e5e6',
            'source_uuid'   => 'df0897b0-dd02-4422-9107-0116ddb096f1',
            'identity_uuid' => 'a7b096e0-1d12-4975-b874-ac28a841e5e6',
        ],
        [
            'seed_uuid'     => '42390be3-e6ae-4d07-b831-5005140d877b',
            'source_uuid'   => 'bf610492-d18c-4a82-b12d-dea6fac78689',
            'identity_uuid' => '42390be3-e6ae-4d07-b831-5005140d877b',
        ],
    ];

    public string $namespaceUuid = 'd615b31f-d51a-4b2f-b59d-ecf532d733a4';
}

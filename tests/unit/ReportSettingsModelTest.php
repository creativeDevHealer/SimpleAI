<?php

use App\Models\ReportSettingsModel;
use CodeIgniter\Test\CIUnitTestCase;

final class ReportSettingsModelTest extends CIUnitTestCase
{
    public function testReportEmailIsEnabledUnlessExplicitlyDisabled(): void
    {
        $model = (new ReflectionClass(ReportSettingsModel::class))
            ->newInstanceWithoutConstructor();

        $this->assertTrue($model->isReportEmailEnabled(null));
        $this->assertTrue($model->isReportEmailEnabled([]));
        $this->assertTrue($model->isReportEmailEnabled(['send_report_email' => null]));
        $this->assertTrue($model->isReportEmailEnabled(['send_report_email' => 1]));
        $this->assertTrue($model->isReportEmailEnabled(['send_report_email' => '1']));
        $this->assertTrue($model->isReportEmailEnabled(['send_report_email' => true]));
        $this->assertFalse($model->isReportEmailEnabled(['send_report_email' => 0]));
        $this->assertFalse($model->isReportEmailEnabled(['send_report_email' => '0']));
        $this->assertFalse($model->isReportEmailEnabled(['send_report_email' => false]));
    }
}

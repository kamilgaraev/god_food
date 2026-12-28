<?php
declare(strict_types=1);
namespace Theobroma\OneC\Tests;

final class ClassicSetExpanderTest
{
    public function testClassicExportsSixAgreedPrices(): void { $this->run('classic'); }
    public function testMultipleSetsKeepAmountsQuantitiesAndDiscount(): void { $this->run('multiple'); }
    public function testFreeSetStillExportsSixComponents(): void { $this->run('free'); }
    public function testRoundingNeverLosesACentOrCreatesNegativeDiscount(): void { $this->run('rounding'); }
    public function testMissingComponentFailsRatherThanDroppingChocolate(): void { $this->run('missing'); }
    public function testOrdinaryProductIsNotExpanded(): void { $this->run('ordinary'); }
    public function testMapperExportsClassicAndOrdinaryItemsTogether(): void { $this->run('mapper'); }
    public function testConfiguredBagIdentifiersTakePriority(): void { $this->run('bag-meta'); }
    private function run(string $scenario): void
    {
        $process=proc_open([PHP_BINARY,__DIR__.'/fixtures/classic-set.php',$scenario],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0)throw new \RuntimeException($stdout.$stderr);
    }
}

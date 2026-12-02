<?php
declare(strict_types=1);
namespace Lunixi\Sdk\Tests\Payment;
use Lunixi\Sdk\Payment\CardRewards;
use Lunixi\Sdk\Exception\ConfigurationException;
use PHPUnit\Framework\TestCase;
final class CardRewardsTest extends TestCase
{
    private const ID = '3f1c2a9e-5b7d-4c1e-9a2b-6d8e0f1a2b3c';
    public function testSelectionPreservesLargeIntegerStrings(): void {
        self::assertSame(['selectionId' => self::ID, 'amountMinor' => '9007199254740993'], CardRewards::selection(self::ID, '9007199254740993'));
        self::assertSame('10000', CardRewards::request(['orderId' => 'order', 'amount' => '10000', 'currency' => 'TRY'])['amount']);
    }
    public function testRejectsNumericMoney(): void {
        $this->expectException(ConfigurationException::class); CardRewards::selection(self::ID, 2000);
    }
    public function testCannotTurnRewardSelectionInto3DS(): void {
        $this->expectException(ConfigurationException::class);
        CardRewards::assertSelection(['card' => ['cardNumber' => '5400000000000004'], 'force3D' => true, 'cardRewardSelection' => CardRewards::selection(self::ID, '2000')]);
    }
}

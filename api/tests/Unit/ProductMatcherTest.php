<?php
namespace Tests\Unit;
use App\Catalog\ProductMatcher;
use PHPUnit\Framework\TestCase;
class ProductMatcherTest extends TestCase {
 public function test_matching(): void {
  $this->assertSame(100,ProductMatcher::score('iPhone 13 128 GB','IPHONE 13 128GB'));
  $this->assertSame(0,ProductMatcher::score('iPhone 13 128GB','iPhone 13 256GB'));
  $this->assertSame(0,ProductMatcher::score('iPhone 13','iPhone 14'));
 }
}

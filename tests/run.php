<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
require '/tmp/bx-assert.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Enums\InvoiceTransactionStatus as State;
use App\Helpers\ExtensionHelper;
use App\Livewire\Invoices\Show;
use App\Models\{BillingAgreement, Category, Credit, Currency, CustomProperty, Gateway, Invoice, InvoiceItem, Price, Product, Role, Service, User, UserSession};
use Illuminate\Support\Facades\{Auth, Cache, DB, Mail};
use Illuminate\Support\{Once, Str};
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentPrices\{Fees, Many};
use Paymenter\Extensions\Others\BloxentPrices\Admin\Pages\{Costs, ManyPrices};
use Paymenter\Extensions\Others\BloxentPrices\Admin\Resources\FeeResource\Pages\ManageFees;
use Paymenter\Extensions\Others\BloxentPrices\Models\{Change, Fee};

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what\n       want ".json_encode($want, 320)."\n       got  ".Str::limit(json_encode($got, 320), 500)."\n";
}
function has(string $what, string $needle, string $in, bool $want = true): void { is($what, $want, str_contains($in, $needle)); }

DB::beginTransaction();
try {
    Mail::fake(); Cache::setDefaultDriver('array'); config(['settings.tax_enabled' => false, 'settings.mail_must_verify' => false, 'settings.credits_enabled' => true]);
    Currency::firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'suffix' => '€', 'format' => '1.000,00']); $code = 'USD'; Currency::firstOrCreate(['code' => $code], ['name' => 'Dollar', 'prefix' => '$', 'format' => '1,000.00']);
    CustomProperty::firstOrCreate(['key' => 'country', 'model' => User::class], ['name' => 'Country', 'type' => 'select', 'non_editable' => false, 'required' => false, 'show_on_invoice' => false, 'allowed_values' => []]); Fee::query()->delete();
    $person = function (?string $country = null, ?int $role = null) { $u = User::withoutEvents(fn () => User::create(['first_name' => 'Anna', 'last_name' => 'Lang', 'email' => strtolower(Str::random(12)).'@example.com', 'password' => 'x'])); $u->forceFill(['role_id' => $role, 'email_verified_at' => now()])->saveQuietly(); if ($country) $u->properties()->create(['name' => 'Country', 'key' => 'country', 'value' => $country, 'custom_property_id' => CustomProperty::where('key', 'country')->value('id')]); return $u->fresh(); };
    $way = fn (string $name, string $ext = 'PayPal') => Gateway::withoutEvents(fn () => tap((new Gateway)->forceFill(['name' => $name, 'extension' => $ext, 'type' => 'gateway', 'enabled' => true]), fn ($g) => $g->save()));
    $bill = function (User $u, float $price = 10, string $money = 'USD') { $i = Invoice::create(['user_id' => $u->id, 'currency_code' => $money, 'due_at' => now()->addWeek(), 'status' => 'pending']); $i->items()->create(['price' => $price, 'quantity' => 1, 'description' => 'Server']); return $i->fresh(); };
    $a = $way('Alpha', 'PayPal'); $b = $way('Beta', 'Stripe'); $us = $person('United States'); $de = $person('Germany'); $no = $person();
    $sum = fn (Invoice $i) => (float) $i->fresh()->total;

    // Counting.
    $f = Fee::create(['gateway_id' => $a->id, 'currency' => 'USD', 'percent' => 3.4, 'fixed' => 0.35, 'spare' => true]);
    is('percent and sum', 0.69, Fees::count($f, 10, $us)); is('Europe is spared', 0.0, Fees::count($f, 10, $de)); is('unknown is spared', 0.0, Fees::count($f, 10, $no)); $f->update(['spare' => false]); is('or not', 0.69, Fees::count($f, 10, $de)); is('nothing of nothing', 0.0, Fees::count($f, 0, $us));
    $f->update(['least' => 1]); is('at least', 1.0, Fees::count($f, 10, $us)); $f->update(['least' => null, 'most' => 2]); is('at most', 2.0, Fees::count($f, 500, $us)); $f->update(['most' => null]);
    is('off', -0.69, Fees::count(new Fee(['percent' => 3.4, 'fixed' => 0.35, 'off' => true, 'spare' => true]), 10, $de)); is('never to nothing', -0.19, Fees::count(new Fee(['percent' => 0, 'fixed' => 5, 'off' => true]), 0.2, $us)); is('no fee', 0.0, Fees::count(null, 10, $us));
    Fee::create(['gateway_id' => $a->id, 'percent' => 1]); is('its money first', 3.4, Fees::of($a->id, 'USD')->percent); is('then every money', 1.0, Fees::of($a->id, 'EUR')->percent); is('none for the other', null, Fees::of($b->id, 'USD'));

    // On a bill.
    $i = $bill($us); is('put', true, Fees::put($i, $a->id)); is('sum', 10.69, $sum($i)); is('and again nothing', false, Fees::put($i->fresh(), $a->id)); is('one line', 2, $i->items()->count()); is('names it', 'Fee for paying with Alpha', $i->items()->latest('id')->value('description'));
    is('the other way', true, Fees::put($i, $b->id)); is('sum as before', 10.0, $sum($i)); is('line is gone', 1, $i->items()->count());
    $c = Fee::create(['gateway_id' => null, 'currency' => null, 'percent' => 5, 'off' => true]); Fees::put($i, null); is('credit is cheaper', 9.5, $sum($i)); is('its words', 'Discount for paying with Credit', $i->items()->latest('id')->value('description'));
    Fees::put($i, $a->id); is('counted from the bill, not from the line', 10.69, $sum($i)); $i2 = $bill($us, 10, 'EUR'); Fees::put($i2, $a->id); is('another money', 10.1, $sum($i2));

    // Money that comes.
    ExtensionHelper::addPayment($i->id, 'PayPal', 10.69, transactionId: 'x1'); $t = $i->transactions()->first(); is('paid', 'paid', $i->fresh()->status); is('nothing changes after', false, Fees::put($i->fresh(), $b->id)); is('stays', 10.69, $sum($i));
    // Other gateways of the same kind may stand in the shop: Paymenter then takes the first one.
    $real = Gateway::where('extension', 'PayPal')->first(); $other = Gateway::where('extension', 'Stripe')->first(); Fee::query()->delete(); Fee::create(['gateway_id' => $real->id, 'currency' => 'USD', 'percent' => 10, 'spare' => false]);
    $j = $bill($us); Fees::put($j, $other->id); is('no fee there', 10.0, $sum($j)); Fees::put($j, $real->id); is('chose the dear one', 11.0, $sum($j)); ExtensionHelper::addPayment($j->id, 'Stripe', 10, transactionId: 'x2'); is('paid with the cheap one that was still open', ['paid', 10.0], [$j->fresh()->status, $sum($j)]);
    $j = $bill($us); Fees::put($j, $real->id); Fees::put($j, $other->id); ExtensionHelper::addPayment($j->id, 'PayPal', 11, transactionId: 'x3'); is('and the other way round', ['paid', 11.0], [$j->fresh()->status, $sum($j)]);
    $j = $bill($us); Fees::put($j, $real->id); ExtensionHelper::addPayment($j->id, 'Stripe', 4, transactionId: 'x4'); is('a part changes nothing', ['pending', 11.0], [$j->fresh()->status, $sum($j)]); is('and closes it', false, Fees::put($j->fresh(), $other->id));
    $j = $bill($us); $j->update(['status' => 'cancelled']); is('not on a cancelled one', false, Fees::put($j->fresh(), $real->id));
    is('the report', true, collect(Fees::report(30))->contains(fn ($r) => $r['currency'] === 'USD' && $r['ours'] >= 1.0));

    // The page people see.
    Once::flush(); Auth::login($us); session(['currency' => 'USD']); $j = $bill($us); $page = Livewire::test(Show::class, ['invoice' => $j, 'showPayModal' => true]); $h = $page->html(); has('says it beside the name', '(+ $1.00)', html_entity_decode($h)); is('name is not written', false, str_contains(Gateway::find($real->id)->name, '$')); is('nor chosen yet', 10.0, $sum($j));
    $page->set('selectedMethod', 'gateway-'.$real->id); is('changes at once', 11.0, $sum($j)); has('new sum', '$11.00', $page->html()); $page->set('selectedMethod', 'gateway-'.$other->id); is('and back', 10.0, $sum($j)); $page->set('selectedMethod', 'gateway-999999'); is('unknown changes nothing', 10.0, $sum($j));
    $page->set('selectedMethod', 'gateway-'.$real->id); Fee::query()->update(['percent' => 20]); $page->call('processPayment'); is('another sum is shown first', [12.0, 'pending'], [$sum($j), $j->fresh()->status]);
    Fee::create(['gateway_id' => null, 'percent' => 10, 'off' => true]); Credit::updateOrCreate(['user_id' => $us->id, 'currency_code' => 'USD'], ['amount' => 50]); $page->set('selectedMethod', 'credit'); has('credit says it too', '(− $1.00)', html_entity_decode($page->html())); $page->call('processPayment'); is('paid with credit', ['paid', 9.0], [$j->fresh()->status, $sum($j)]); is('credit left', 41.0, (float) Credit::where('user_id', $us->id)->value('amount'));
    Auth::logout();

    // Renewals from a saved card.
    $cat = Category::create(['name' => 'Games', 'slug' => 'g-'.Str::lower(Str::random(6))]); $sub = Category::create(['name' => 'Small', 'slug' => 's-'.Str::lower(Str::random(6)), 'parent_id' => $cat->id]); $far = Category::create(['name' => 'Far', 'slug' => 'f-'.Str::lower(Str::random(6))]);
    $product = function (string $name, $in, float $price, float $setup = 0) { $p = Product::create(['name' => $name, 'slug' => 'p-'.Str::lower(Str::random(8)), 'category_id' => $in->id]); $plan = $p->plans()->create(['name' => 'Month', 'type' => 'recurring', 'billing_unit' => 'month', 'billing_period' => 1]); $plan->prices()->create(['currency_code' => 'USD', 'price' => $price, 'setup_fee' => $setup]); $plan->prices()->create(['currency_code' => 'EUR', 'price' => $price, 'setup_fee' => 0]); return $p; };
    $one = $product('Stone', $sub, 4.2, 2); $two = $product('Iron', $cat, 9.99); $three = $product('Boat', $far, 7); $gift = $product('Gift', $cat, 0);
    $deal = BillingAgreement::withoutEvents(fn () => tap((new BillingAgreement)->forceFill(['ulid' => (string) Str::ulid(), 'user_id' => $us->id, 'gateway_id' => $real->id, 'name' => 'Card', 'external_reference' => 'r', 'type' => 'visa']), fn ($x) => $x->save()));
    $runs = Service::withoutEvents(fn () => tap((new Service)->forceFill(['user_id' => $us->id, 'product_id' => $one->id, 'plan_id' => $one->plans->first()->id, 'price' => 4.2, 'quantity' => 1, 'currency_code' => 'USD', 'status' => 'active', 'expires_at' => now()->addMonth(), 'billing_agreement_id' => $deal->id]), fn ($x) => $x->save()));
    $renew = function () use ($us, $runs) { $n = Invoice::create(['user_id' => $us->id, 'currency_code' => 'USD', 'due_at' => now(), 'status' => 'pending']); $n->items()->create(['reference_id' => $runs->id, 'reference_type' => Service::class, 'price' => 4.2, 'quantity' => 1, 'description' => 'Stone']); return $n; };
    is('credit is enough', 4.2, $sum($renew())); Credit::where('user_id', $us->id)->update(['amount' => 0]); is('from the card', 5.04, $sum($renew())); $runs->forceFill(['billing_agreement_id' => null])->saveQuietly(); is('no card, no fee', 4.2, $sum($renew()));

    // Ends.
    is('to 99', [4.99, 9.99, 0.99, 10.99], array_map(fn ($x) => Many::end($x, '99'), [4.62, 10.2, 0.1, 10.8])); is('to 49 or 99', [4.49, 4.99, 0.49], array_map(fn ($x) => Many::end($x, '49'), [4.62, 4.8, 0.2])); is('whole', [5.0, 1.0], array_map(fn ($x) => Many::end($x, '00'), [4.62, 0.2])); is('cent', 4.62, Many::end(4.62, '')); is('to 90 and 95', [4.9, 4.95], [Many::end(4.7, '90'), Many::end(4.7, '95')]);

    // Many at once.
    $rule = ['how' => 'percent', 'by' => 10, 'end' => '', 'what' => 'price', 'categories' => [$cat->id], 'for' => ['new'], 'currency' => 'USD']; $rows = Many::look($rule); is('a category and what is in it', ['Stone, Month', 'Iron, Month'], $rows->pluck('label')->all()); is('new prices', [4.62, 10.99], $rows->pluck('new')->all());
    is('by word', 1, Many::look(['word' => 'boa'] + ['categories' => []] + $rule)->count()); is('by product', 1, Many::look(['products' => [(string) $two->id]] + $rule)->count()); is('by time', [2, 0], [Many::look(['every' => 'month-1'] + $rule)->count(), Many::look(['every' => 'year-1'] + $rule)->count()]); is('setup only', [2.2], Many::look(['what' => 'setup'] + $rule)->pluck('new_setup')->all());
    is('running too', ['price', 'price', 'service'], Many::look(['for' => ['new', 'running']] + $rule)->pluck('kind')->all()); is('never below zero', [0.0], array_map(fn ($x) => Many::end($x, '99') < 0 ? 1.0 : 0.0, [-3.0]));
    $now = fn ($p, $m = 'USD') => (float) $p->plans()->first()->prices()->where('currency_code', $m)->value('price');
} catch (Throwable $e) {
    $bad++; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 900)."\n";
}
try {
    // The admin pages.
    $role = Role::create(['name' => 'All', 'permissions' => ['*']]); $boss = $person(null, $role->id); $read = $person(null, Role::create(['name' => 'Read', 'permissions' => ['admin.bxprices.view']])->id); $none = $person(null, Role::create(['name' => 'None', 'permissions' => []])->id);
    Filament\Facades\Filament::setCurrentPanel('admin'); Once::flush(); Auth::login($boss); $running = ['for' => ['new', 'running']] + $rule;
    $page = Livewire::test(ManyPrices::class); foreach (['how' => 'percent', 'by' => '10', 'categories' => [(string) $cat->id], 'currency' => 'USD', 'for' => ['new', 'running']] as $k => $v) $page->set("rule.$k", $v);
    $page->call('write'); is('nothing without looking', 4.2, $now($one)); $page->assertNotified('Look at the list first'); $page->call('look')->set('rule.by', '11')->call('write'); is('nor after another number', 4.2, $now($one)); $page->set('rule.by', '10')->set('find', 'Sto%'); is('a percent sign is a letter', false, str_contains(Str::after($page->html(), 'rule.products'), '>Stone</option>')); $page->set('find', 'Ston'); has('finds a product', '>Stone</option>', $page->html()); $page->call('look'); has('the list', 'Stone, Month', $page->html()); has('counts', '3 prices would change', $page->html()); $three->plans()->first(); Price::whereIn('plan_id', $two->plans->pluck('id'))->where('currency_code', 'USD')->update(['price' => 12]);
    $page->call('write'); is('written', 4.62, $now($one)); is('changed meanwhile stays', 12.0, $now($two)); is('the other money stays', 4.2, $now($one, 'EUR')); is('the running one', 4.62, (float) $runs->fresh()->price); $c = Change::latest('id')->first(); is('kept in a list', [2, '+10 %', $boss->id], [$c->count, $c->name, $c->user_id]);
    $runs->fresh()->forceFill(['price' => 3])->saveQuietly(); $page->call('undo', $c->id); is('back', 4.2, $now($one)); is('by hand stays', 3.0, (float) $runs->fresh()->price); is('and is counted', 1, $c->fresh()->kept); is('not twice', 0, Many::undo($c)); has('says so', 'Taken back, 1 kept', $page->html());
    $page->set('rule.how', 'to')->set('rule.by', '0')->call('look'); has('zero is refused', 'has to be above zero', $page->html()); $page->set('rule.how', 'percent')->set('rule.by', '-100')->call('look'); has('nothing left', 'nothing would be left', $page->html()); $page->set('rule.every', "month-1' or 1=1")->set('rule.by', '5')->call('look'); $page->assertHasErrors('rule.every');
    $page = Livewire::test(ManageFees::class); $page->mountAction('create'); foreach (['gateway_id' => $b->id, 'currency' => 'USD', 'off' => 0, 'percent' => 2, 'fixed' => 0.3] as $k => $v) $page->set("mountedActions.0.data.$k", $v); $page->callMountedAction(); is('no word of refusal', [], $page->errors()->all()); is('made by the form', 1, Fee::where('gateway_id', $b->id)->where('percent', 2)->count()); has('shown', '+ 2 % + 0.30 USD', $page->html()); has('the costs', 'It kept', Livewire::test(Costs::class)->html());
    foreach ([[$boss, 200, 200], [$read, 200, 200], [$none, 403, 403]] as [$who, $x, $y]) { Once::flush(); Auth::login($who); is('may see', [$x === 200, $y === 200], [ManyPrices::canAccess(), Costs::canAccess()]); }
    Once::flush(); Auth::login($read); $page = Livewire::test(ManyPrices::class)->set('rule.by', '10')->call('look')->call('write'); is('only looking', 4.2, $now($one)); is('and no undo', null, tap(Change::create(['name' => 'x', 'rule' => []]), fn ($x) => $page->call('undo', $x->id))->fresh()->undone_at);

    // Seven languages.
    foreach (['en', 'ar', 'de', 'es', 'fr', 'ru', 'zh'] as $t) { app()->setLocale($t); foreach (['fee', 'off', 'credit', 'look'] as $k) has("$k in $t", 'bxprices::', __("bxprices::t.$k"), false); } app()->setLocale('en');
} catch (Throwable $e) {
    $bad++; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 900)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($bad ? 1 : 0);

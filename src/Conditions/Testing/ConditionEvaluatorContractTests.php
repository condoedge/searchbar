<?php

namespace Kompo\Searchbar\Conditions\Testing;

use Illuminate\Database\Eloquent\Model;
use Kompo\Searchbar\Conditions\Contracts\ConditionContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionEvaluatorContract;
use Kompo\Searchbar\Conditions\Contracts\EvaluationScope;
use Kompo\Searchbar\Conditions\Contracts\InvalidConditionException;

/**
 * What every ConditionEvaluatorContract must do: run against the fake and the real evaluator, so consumer tests written
 * on the fake hold on the real one. The using test provides the evaluator and data in its own condition format.
 */
trait ConditionEvaluatorContractTests
{
    abstract protected function evaluator(): ConditionEvaluatorContract;

    abstract protected function rootModel(): string;

    /** A model class that is not rootModel(), to check a condition refuses its queries. */
    abstract protected function otherModel(): string;

    abstract protected function emptyCondition(): ConditionContract;

    /** @return array{0: ConditionContract, 1: Model[], 2: Model[]}  [condition, matching records, others], created for it */
    abstract protected function conditionWithRecords(): array;

    /** The stored array of a condition on rootModel() naming a filter that doesn't exist. */
    abstract protected function storedConditionWithMissingFilter(): array;

    protected function scope(): EvaluationScope
    {
        return new EvaluationScope(null);
    }

    public function test_contract_apply_keeps_only_matching_records(): void
    {
        [$condition, $matching, $notMatching] = $this->conditionWithRecords();
        $ids = $this->idsOf([...$matching, ...$notMatching]);

        $found = $this->evaluator()->apply($this->rootQuery()->whereKey($ids), $condition, $this->scope())->pluck($this->keyName());

        $this->assertEqualsCanonicalizing($this->idsOf($matching), $found->all());
    }

    public function test_contract_apply_keeps_the_callers_constraints(): void
    {
        [$condition, $matching] = $this->conditionWithRecords();
        $kept = $matching[0];

        $found = $this->evaluator()->apply($this->rootQuery()->whereKey($kept->getKey()), $condition, $this->scope())->pluck($this->keyName());

        $this->assertEquals([$kept->getKey()], $found->all());
    }

    public function test_contract_matches_agrees_with_apply(): void
    {
        [$condition, $matching, $notMatching] = $this->conditionWithRecords();

        foreach ($matching as $record) {
            $this->assertTrue($this->evaluator()->matches($record, $condition, $this->scope()), 'Should match ' . $record->getKey());
        }

        foreach ($notMatching as $record) {
            $this->assertFalse($this->evaluator()->matches($record, $condition, $this->scope()), 'Should not match ' . $record->getKey());
        }
    }

    public function test_contract_empty_condition_leaves_the_query_unchanged(): void
    {
        [, $matching, $notMatching] = $this->conditionWithRecords();
        $ids = $this->idsOf([...$matching, ...$notMatching]);
        $empty = $this->emptyCondition();

        $this->assertTrue($empty->isEmpty());
        $this->assertEquals(
            count($ids),
            $this->evaluator()->apply($this->rootQuery()->whereKey($ids), $empty, $this->scope())->count(),
        );
    }

    public function test_contract_stored_form_round_trips(): void
    {
        [$condition, $matching, $notMatching] = $this->conditionWithRecords();
        $json = json_encode($condition->toArray(), JSON_THROW_ON_ERROR);

        foreach ([$condition->toArray(), $json] as $stored) {
            $read = $this->evaluator()->fromArray($stored);

            $this->assertSame($condition->rootModel(), $read->rootModel());
            $this->assertEquals($condition->toArray(), $read->toArray());
            $this->assertTrue($this->evaluator()->matches($matching[0], $read, $this->scope()));
            $this->assertFalse($this->evaluator()->matches($notMatching[0], $read, $this->scope()));
        }
    }

    public function test_contract_nothing_stored_reads_as_null(): void
    {
        $this->assertNull($this->evaluator()->fromArray(null));
        $this->assertNull($this->evaluator()->fromArray(''));
    }

    public function test_contract_something_that_is_not_a_condition_is_refused(): void
    {
        $this->expectException(InvalidConditionException::class);

        $this->evaluator()->fromArray('{"not": "a condition"}');
    }

    public function test_contract_missing_filter_loads_but_is_reported_and_not_evaluated(): void
    {
        $condition = $this->evaluator()->fromArray($this->storedConditionWithMissingFilter());

        $this->assertNotNull($condition, 'A stored condition must still load when a filter disappeared.');

        $validation = $this->evaluator()->validate($condition);
        $this->assertFalse($validation->isValid());
        $this->assertNotEmpty($validation->missingFilters);

        $this->expectException(InvalidConditionException::class);
        $this->evaluator()->apply($this->rootQuery(), $condition, $this->scope());
    }

    public function test_contract_condition_refuses_a_query_of_another_model(): void
    {
        [$condition] = $this->conditionWithRecords();

        $this->expectException(InvalidConditionException::class);

        $this->evaluator()->apply($this->otherModel()::query(), $condition, $this->scope());
    }

    public function test_contract_valid_condition_validates_and_describes(): void
    {
        [$condition] = $this->conditionWithRecords();

        $this->assertTrue($this->evaluator()->validate($condition)->isValid());
        $this->assertNotSame('', trim($this->evaluator()->describe($condition)));
        $this->assertArrayHasKey($this->rootModel(), $this->evaluator()->rootModels());
    }

    protected function rootQuery()
    {
        return $this->rootModel()::query();
    }

    protected function keyName(): string
    {
        return (new ($this->rootModel()))->getKeyName();
    }

    /** @param  Model[]  $records */
    protected function idsOf(array $records): array
    {
        return array_map(fn (Model $record) => $record->getKey(), $records);
    }
}

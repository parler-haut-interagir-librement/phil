<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Bank;

use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Bank\QuestionBank;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\Stimulus;
use Phil\Assessment\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuestionBank::class)]
#[CoversClass(InMemoryQuestionRepository::class)]
#[CoversClass(UnknownQuestion::class)]
final class QuestionBankTest extends TestCase
{
    public function testACorrectedQuestionIsTheNextVersionOfTheSameOne(): void
    {
        $repository = new InMemoryQuestionRepository();
        $bank = new QuestionBank($repository);
        $first = $bank->save(Samples::single()->withVersion(7));

        self::assertSame(1, $first->version);
        self::assertTrue($bank->exists('capital'));
        self::assertFalse($bank->exists('other'));

        $corrected = new Question('capital', 1, 'Which city is the capital of France today?', Samples::single()->interaction);
        $second = $bank->save($corrected);

        self::assertSame(2, $second->version);
        self::assertSame($second, $repository->latest('capital'));
        self::assertSame($first, $repository->find('capital', 1));
        self::assertNull($repository->find('capital', 3));
        self::assertNull($repository->latest('other'));
        self::assertSame([$second], $repository->all());
    }

    public function testAQuestionThatDoesNotDifferAddsNothing(): void
    {
        $repository = new InMemoryQuestionRepository();
        $bank = new QuestionBank($repository);
        $first = $bank->save(Samples::single());

        self::assertSame($first, $bank->save(Samples::single()->withVersion(5)));
        self::assertNull($repository->find('capital', 2));
    }

    public function testAQuestionOfAnotherTypeIsAnotherQuestion(): void
    {
        $bank = new QuestionBank(new InMemoryQuestionRepository());
        $bank->save(Samples::single());

        $this->expectException(InvalidQuestion::class);
        $this->expectExceptionMessageIsOrContains('The question "capital" is of the type "single_choice": a question of another type is another question.');

        $bank->save(new Question('capital', 1, 'Paris is the capital.', new TrueFalseInteraction(true)));
    }

    public function testAStimulusIsVersionedAsAQuestion(): void
    {
        $repository = new InMemoryQuestionRepository();
        $bank = new QuestionBank($repository);
        $first = $bank->saveStimulus(Samples::stimulus()->withVersion(4));

        self::assertSame(1, $first->version);
        self::assertSame($first, $bank->saveStimulus(Samples::stimulus()));
        self::assertSame(2, $bank->saveStimulus(new Stimulus('passage', 1, 'The solar system', 'Eight planets go round the Sun.'))->version);
        self::assertSame(3, $bank->saveStimulus(new Stimulus('passage', 1, 'Planets', 'Eight planets go round the Sun.'))->version);
        self::assertSame(3, $repository->latestStimulus('passage')?->version);
        self::assertSame($first, $repository->findStimulus('passage', 1));
        self::assertNull($repository->latestStimulus('other'));
    }

    public function testAVersionOnceAddedNeverChanges(): void
    {
        $repository = new InMemoryQuestionRepository();
        $repository->add(Samples::single());
        $repository->addStimulus(Samples::stimulus());

        try {
            $repository->add(Samples::single());
            self::fail('A version is added once.');
        } catch (InvalidQuestion $invalidQuestion) {
            self::assertSame('The version 1 of the question "capital" exists.', $invalidQuestion->getMessage());
        }

        $this->expectExceptionMessageIsOrContains('The version 1 of the stimulus "passage" exists.');

        $repository->addStimulus(Samples::stimulus());
    }

    public function testQuestionsNamedByDigitsAreKeptAsTheOthers(): void
    {
        $repository = new InMemoryQuestionRepository();
        $repository->add(new Question('12', 1, 'Stem', new TrueFalseInteraction(true)));
        $repository->add(new Question('earth', 1, 'Stem', new TrueFalseInteraction(true)));

        self::assertSame(['12', 'earth'], array_map(static fn (Question $question): string => $question->id, $repository->all()));
    }

    public function testTheMessagesOfAnUnknownQuestion(): void
    {
        self::assertSame('The bank holds no question "q".', UnknownQuestion::named('q')->getMessage());
        self::assertSame('The bank holds no version 2 of the question "q".', UnknownQuestion::named('q', 2)->getMessage());
        self::assertSame('The bank holds no stimulus "s".', UnknownQuestion::stimulus('s')->getMessage());
        self::assertSame('The bank holds no version 2 of the stimulus "s".', UnknownQuestion::stimulus('s', 2)->getMessage());
    }
}

<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit\Section;

use Closure;
use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Section\Action;
use Phil\LandingPages\Section\Benefit;
use Phil\LandingPages\Section\Benefits;
use Phil\LandingPages\Section\CallToAction;
use Phil\LandingPages\Section\Faq;
use Phil\LandingPages\Section\Form;
use Phil\LandingPages\Section\Hero;
use Phil\LandingPages\Section\Image;
use Phil\LandingPages\Section\Proof;
use Phil\LandingPages\Section\Question;
use Phil\LandingPages\Section\SectionKind;
use Phil\LandingPages\Section\Testimonial;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Action::class)]
#[CoversClass(Benefit::class)]
#[CoversClass(Benefits::class)]
#[CoversClass(CallToAction::class)]
#[CoversClass(Faq::class)]
#[CoversClass(Form::class)]
#[CoversClass(Hero::class)]
#[CoversClass(Image::class)]
#[CoversClass(Proof::class)]
#[CoversClass(Question::class)]
#[CoversClass(Testimonial::class)]
#[CoversClass(SectionKind::class)]
#[CoversClass(InvalidLandingPage::class)]
final class SectionsTest extends TestCase
{
    public function testAHeroWithEveryPart(): void
    {
        $hero = new Hero(' Play ', ' Lead ', new Action(' Go ', '#go'), new Image('/a.jpg', ' A hall ', 10, 20));

        self::assertSame(SectionKind::Hero, $hero->kind());
        self::assertSame('Play', $hero->headline);
        self::assertSame('Lead', $hero->lead);
        self::assertSame('Go', $hero->action?->label);
        self::assertSame('#go', $hero->action->href);
        self::assertSame('/a.jpg', $hero->image?->src);
        self::assertSame('A hall', $hero->image->alt);
        self::assertSame(10, $hero->image->width);
        self::assertSame(20, $hero->image->height);
        self::assertSame(['Play', 'Lead', 'Go', 'A hall'], $hero->texts());
        self::assertSame(0, $hero->itemCount());
    }

    public function testAHeroAlone(): void
    {
        $hero = new Hero('Play', ' ');

        self::assertNull($hero->lead);
        self::assertNull($hero->action);
        self::assertNull($hero->image);
        self::assertSame(['Play'], $hero->texts());
    }

    public function testADecorativeImageHasAnEmptyAlternative(): void
    {
        $image = new Image('/a.jpg', ' ');

        self::assertSame('', $image->alt);
        self::assertNull($image->width);
        self::assertNull($image->height);
        self::assertSame(['Play', ''], new Hero('Play', image: $image)->texts());
    }

    public function testAnImageOfOnePixel(): void
    {
        $image = new Image('/a.jpg', 'A', 1, 1);

        self::assertSame(1, $image->width);
        self::assertSame(1, $image->height);
    }

    #[DataProvider('emptySizes')]
    public function testAnImageIsAtLeastOnePixel(?int $width, ?int $height): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The size of an image is at least 1 pixel.'));

        new Image('/a.jpg', 'A', $width, $height);
    }

    /**
     * @return iterable<string, array{int|null, int|null}>
     */
    public static function emptySizes(): iterable
    {
        yield 'width' => [0, null];
        yield 'height' => [null, 0];
        yield 'width beside a height' => [0, 10];
        yield 'height beside a width' => [10, -1];
    }

    public function testAnImageComesFromASafeAddress(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The address of an image is a path of the site or an address in http, https.'));

        new Image('javascript:alert(1)', 'A');
    }

    public function testAnActionHasALabelAndASafeAddress(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The address of an action is a path of the site or an address in http, https, mailto, tel.'));

        new Action('Go', 'javascript:alert(1)');
    }

    public function testAProofSection(): void
    {
        $proof = new Proof([new Testimonial(' Great. ', ' Alex ', ' Organizer '), new Testimonial('Fun.', 'Sam')], ' They came ');

        self::assertSame(SectionKind::Proof, $proof->kind());
        self::assertSame('They came', $proof->title);
        self::assertSame('Great.', $proof->testimonials[0]->quote);
        self::assertSame('Alex', $proof->testimonials[0]->author);
        self::assertSame('Organizer', $proof->testimonials[0]->role);
        self::assertNull($proof->testimonials[1]->role);
        self::assertSame(['They came', 'Great.', 'Alex', 'Organizer', 'Fun.', 'Sam'], $proof->texts());
        self::assertSame(2, $proof->itemCount());
        self::assertSame(['Fun.', 'Sam'], new Proof([new Testimonial('Fun.', 'Sam')])->texts());
    }

    public function testABenefitsSection(): void
    {
        $benefits = new Benefits([new Benefit(' Games ', ' Many. '), new Benefit('Food')], ' Why ');

        self::assertSame(SectionKind::Benefits, $benefits->kind());
        self::assertSame('Why', $benefits->title);
        self::assertSame('Games', $benefits->benefits[0]->title);
        self::assertSame('Many.', $benefits->benefits[0]->text);
        self::assertNull($benefits->benefits[1]->text);
        self::assertSame(['Why', 'Games', 'Many.', 'Food'], $benefits->texts());
        self::assertSame(2, $benefits->itemCount());
        self::assertSame(['Food'], new Benefits([new Benefit('Food')])->texts());
    }

    public function testAQuestionsSection(): void
    {
        $faq = new Faq([new Question(' Free? ', ' Yes. '), new Question('Where?', 'Here.')], ' Questions ');

        self::assertSame(SectionKind::Faq, $faq->kind());
        self::assertSame('Questions', $faq->title);
        self::assertSame('Free?', $faq->questions[0]->question);
        self::assertSame('Yes.', $faq->questions[0]->answer);
        self::assertSame(['Questions', 'Free?', 'Yes.', 'Where?', 'Here.'], $faq->texts());
        self::assertSame(2, $faq->itemCount());
        self::assertSame(['Where?', 'Here.'], new Faq([new Question('Where?', 'Here.')])->texts());
    }

    public function testACallToAction(): void
    {
        $callToAction = new CallToAction(new Action('Go', '/go'), ' Ready? ', ' Until March. ');

        self::assertSame(SectionKind::CallToAction, $callToAction->kind());
        self::assertSame('Ready?', $callToAction->title);
        self::assertSame('Until March.', $callToAction->note);
        self::assertSame('/go', $callToAction->action->href);
        self::assertSame(['Ready?', 'Until March.', 'Go'], $callToAction->texts());
        self::assertSame(0, $callToAction->itemCount());
        self::assertSame(['Go'], new CallToAction(new Action('Go', '/go'))->texts());
    }

    public function testAFormSection(): void
    {
        $form = new Form('volunteer_signup-2', ' Join ');

        self::assertSame(SectionKind::Form, $form->kind());
        self::assertSame('volunteer_signup-2', $form->form);
        self::assertSame('Join', $form->title);
        self::assertSame(['Join'], $form->texts());
        self::assertSame(0, $form->itemCount());
        self::assertSame([], new Form('a')->texts());
        self::assertSame(str_repeat('a', 100), new Form(str_repeat('a', 100))->form);
    }

    #[DataProvider('refusedForms')]
    public function testAFormIsNamedByItsHandle(string $form): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The handle of a form is up to 100 lowercase letters, digits, "-" and "_".'));

        new Form($form);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedForms(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Signup'];
        yield 'leading dash' => ['-signup'];
        yield 'space' => ['sign up'];
        yield 'trailing line break' => ["signup\n"];
        yield 'too long' => [str_repeat('a', 101)];
        yield 'prefix' => ['<signup'];
    }

    /**
     * @param Closure(): mixed $build
     */
    #[DataProvider('emptyLists')]
    public function testAListSectionListsSomething(Closure $build, string $reason): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because($reason));

        $build();
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function emptyLists(): iterable
    {
        yield 'proof' => [static fn (): Proof => new Proof([]), 'A proof section holds at least one testimonial.'];
        yield 'benefits' => [static fn (): Benefits => new Benefits([]), 'A benefits section holds at least one benefit.'];
        yield 'questions' => [static fn (): Faq => new Faq([]), 'A questions section holds at least one question.'];
    }

    /**
     * @param Closure(): mixed $build
     */
    #[DataProvider('blankTexts')]
    public function testEveryTextNamesWhatItIs(Closure $build, string $reason): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because($reason));

        $build();
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function blankTexts(): iterable
    {
        $bad = "\x00";

        yield 'headline' => [static fn (): Hero => new Hero(' '), 'The headline of a hero is not blank.'];
        yield 'lead' => [static fn (): Hero => new Hero('A', $bad), 'The lead of a hero holds no control character.'];
        yield 'action label' => [static fn (): Action => new Action(' ', '/'), 'The label of an action is not blank.'];
        yield 'alternative' => [static fn (): Image => new Image('/a.jpg', $bad), 'The text alternative of an image holds no control character.'];
        yield 'quote' => [static fn (): Testimonial => new Testimonial(' ', 'A'), 'The quote of a testimonial is not blank.'];
        yield 'author' => [static fn (): Testimonial => new Testimonial('A', ' '), 'The author of a testimonial is not blank.'];
        yield 'role' => [static fn (): Testimonial => new Testimonial('A', 'B', $bad), 'The role of a testimonial author holds no control character.'];
        yield 'proof title' => [static fn (): Proof => new Proof([new Testimonial('A', 'B')], $bad), 'The title of a proof section holds no control character.'];
        yield 'benefit title' => [static fn (): Benefit => new Benefit(' '), 'The title of a benefit is not blank.'];
        yield 'benefit text' => [static fn (): Benefit => new Benefit('A', $bad), 'The text of a benefit holds no control character.'];
        yield 'benefits title' => [static fn (): Benefits => new Benefits([new Benefit('A')], $bad), 'The title of a benefits section holds no control character.'];
        yield 'question' => [static fn (): Question => new Question(' ', 'A'), 'A question is not blank.'];
        yield 'answer' => [static fn (): Question => new Question('A', ' '), 'The answer to a question is not blank.'];
        yield 'questions title' => [static fn (): Faq => new Faq([new Question('A', 'B')], $bad), 'The title of a questions section holds no control character.'];
        yield 'call to action title' => [static fn (): CallToAction => new CallToAction(new Action('A', '/'), $bad), 'The title of a call to action holds no control character.'];
        yield 'call to action note' => [static fn (): CallToAction => new CallToAction(new Action('A', '/'), null, $bad), 'The note of a call to action holds no control character.'];
        yield 'form title' => [static fn (): Form => new Form('a', $bad), 'The title of a form section holds no control character.'];
    }
}

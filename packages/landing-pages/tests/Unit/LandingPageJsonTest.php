<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit;

use DateTimeImmutable;
use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Exception\UnsupportedSection;
use Phil\LandingPages\LandingPage;
use Phil\LandingPages\LandingPageJson;
use Phil\LandingPages\Limits;
use Phil\LandingPages\Section\Hero;
use Phil\LandingPages\Tests\Support\Custom;
use Phil\LandingPages\Tests\Support\Pages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LandingPageJson::class)]
#[CoversClass(InvalidLandingPage::class)]
#[CoversClass(UnsupportedSection::class)]
final class LandingPageJsonTest extends TestCase
{
    private const string MINIMAL = '{"slug":"launch","title":"Launch","sections":[{"kind":"hero","headline":"New"}]}';

    public function testAFullPageReadsAndWritesBack(): void
    {
        $json = new LandingPageJson();

        self::assertEquals(Pages::full(), $json->decode(Pages::FULL_JSON));
        self::assertSame(Pages::FULL_JSON, $json->encode(Pages::full()));
    }

    public function testAMinimalPageLeavesItsEmptyPartsOut(): void
    {
        $json = new LandingPageJson();

        self::assertSame(self::MINIMAL, $json->encode(Pages::minimal()));
        self::assertEquals(Pages::minimal(), $json->decode(self::MINIMAL));
        self::assertSame(['slug' => 'launch', 'title' => 'Launch', 'sections' => [['kind' => 'hero', 'headline' => 'New']]], $json->toArray(Pages::minimal()));
    }

    public function testAPageIsReadFromAnArray(): void
    {
        self::assertEquals(Pages::minimal(), new LandingPageJson()->fromArray(['slug' => 'launch', 'title' => 'Launch', 'sections' => [['kind' => 'hero', 'headline' => 'New']]]));
    }

    public function testTheItemsAreWrittenAsArrays(): void
    {
        $sections = new LandingPageJson()->toArray(Pages::full())['sections'];

        self::assertIsArray($sections);
        self::assertSame(['kind' => 'faq', 'title' => 'Questions', 'questions' => [['question' => 'Is it free?', 'answer' => 'Yes.']]], $sections[4]);
    }

    public function testListsAtTheirLimitsAreRead(): void
    {
        $page = new LandingPageJson(new Limits(maxSections: 2, maxItems: 2))->decode('{"slug":"a","title":"A","sections":[{"kind":"hero","headline":"New"},{"kind":"faq","questions":[{"question":"A","answer":"B"},{"question":"C","answer":"D"}]}]}');

        self::assertCount(2, $page->sections);
        self::assertSame(2, $page->sections[1]->itemCount());
    }

    public function testOptionalPartsMayBeNullOrAbsent(): void
    {
        $page = new LandingPageJson()->decode('{"slug":"launch","title":"Launch","description":null,"noindex":false,"publishedFrom":null,"sections":[{"kind":"hero","headline":"New","lead":null,"action":null,"image":{"src":"/a.jpg","alt":"","width":null}},{"kind":"proof","testimonials":[{"quote":"A","author":"B","role":null}]},{"kind":"benefits","title":null,"benefits":[{"title":"A"}]},{"kind":"call-to-action","action":{"label":"Go","href":"/go"}},{"kind":"faq","questions":[{"question":"A","answer":"B"}]},{"kind":"form","form":"signup"}]}');

        self::assertNull($page->description);
        self::assertFalse($page->noindex);
        self::assertNull($page->schedule->publishedFrom);
        self::assertSame('{"slug":"launch","title":"Launch","sections":[{"kind":"hero","headline":"New","image":{"src":"/a.jpg","alt":""}},{"kind":"proof","testimonials":[{"quote":"A","author":"B"}]},{"kind":"benefits","benefits":[{"title":"A"}]},{"kind":"call-to-action","action":{"label":"Go","href":"/go"}},{"kind":"faq","questions":[{"question":"A","answer":"B"}]},{"kind":"form","form":"signup"}]}', new LandingPageJson()->encode($page));
    }

    public function testAMomentKeepsItsOffset(): void
    {
        $page = new LandingPageJson()->decode('{"slug":"launch","title":"Launch","sections":[{"kind":"hero","headline":"New"}],"publishedFrom":"2027-01-01T09:00:00Z","expiresAt":"2027-02-01T09:00:00+01:00"}');

        self::assertEquals(new DateTimeImmutable('2027-01-01T09:00:00+00:00'), $page->schedule->publishedFrom);
        self::assertSame('+01:00', $page->schedule->expiresAt?->format('P'));
        self::assertSame('2027-02-01T09:00:00+01:00', $page->schedule->expiresAt->format(\DATE_ATOM));
    }

    #[DataProvider('refusedMoments')]
    public function testAMomentIsADateAndTimeWithItsOffset(string $moment): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The expiresAt of a page is a date and time with its offset, such as 2026-12-01T09:00:00-05:00.'));

        new LandingPageJson()->decode('{"slug":"launch","title":"Launch","sections":[{"kind":"hero","headline":"New"}],"expiresAt":"'.$moment.'"}');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedMoments(): iterable
    {
        yield 'a date' => ['2027-01-01'];
        yield 'no offset' => ['2027-01-01T09:00:00'];
        yield 'a month too far' => ['2027-13-01T09:00:00+00:00'];
        yield 'words' => ['tomorrow'];
        yield 'trailing text' => ['2027-01-01T09:00:00+00:00 and more'];
    }

    public function testAMomentIsAString(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The publishedFrom of a page is a string.'));

        new LandingPageJson()->decode('{"slug":"launch","title":"Launch","sections":[{"kind":"hero","headline":"New"}],"publishedFrom":1}');
    }

    public function testADocumentHasAtMostItsBytes(): void
    {
        $json = new LandingPageJson(new Limits(maxDocumentBytes: \strlen(self::MINIMAL)));
        self::assertSame(self::MINIMAL, $json->encode($json->decode(self::MINIMAL)));

        $tight = new LandingPageJson(new Limits(maxDocumentBytes: \strlen(self::MINIMAL) - 1));

        try {
            $tight->decode(self::MINIMAL);
            self::fail('A document past the limit is read.');
        } catch (InvalidLandingPage $invalidLandingPage) {
            self::assertSame(\sprintf('A page has at most %d bytes.', \strlen(self::MINIMAL) - 1), $invalidLandingPage->getMessage());
        }

        $this->expectExceptionObject(InvalidLandingPage::because(\sprintf('A page has at most %d bytes.', \strlen(self::MINIMAL) - 1)));

        $tight->encode(Pages::minimal());
    }

    public function testThePageIsWrittenWithinTheLimits(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('A text has at most 3 bytes.'));

        new LandingPageJson(new Limits(maxTextBytes: 3))->toArray(Pages::minimal());
    }

    public function testThePageIsReadWithinTheLimits(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('A text has at most 3 bytes.'));

        new LandingPageJson(new Limits(maxTextBytes: 3))->decode(self::MINIMAL);
    }

    public function testAnApplicationSectionIsNotWritten(): void
    {
        $this->expectExceptionObject(UnsupportedSection::for(new Custom()));

        new LandingPageJson()->encode(new LandingPage('launch', 'Launch', [new Hero('New'), new Custom()]));
    }

    #[DataProvider('refusedDocuments')]
    public function testADocumentIsRefusedWithItsReason(string $document, string $reason): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because($reason));

        new LandingPageJson(new Limits(maxSections: 2, maxItems: 2))->decode($document);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedDocuments(): iterable
    {
        $page = static fn (string $sections): string => '{"slug":"launch","title":"Launch","sections":['.$sections.']}';

        yield 'not JSON' => ['{', 'A page is JSON: Syntax error'];
        yield 'too deep' => [$page('{"kind":"hero","headline":"New","image":{"src":[[[[["x"]]]]]}}'), 'A page is JSON: Maximum stack depth exceeded'];
        yield 'a list' => ['[1]', 'A page is an object.'];
        yield 'a string' => ['"page"', 'A page is an object.'];
        yield 'no sections' => ['{}', 'The sections of a page are a list.'];
        yield 'sections as an object' => ['{"slug":"a","title":"A","sections":{"a":1}}', 'The sections of a page are a list.'];
        yield 'too many sections' => [$page('{},{},{}'), 'The sections of a page are at most 2.'];
        yield 'unknown page field' => ['{"slug":"a","title":"A","sections":[],"layout":"free"}', 'A page has no field "layout".'];
        yield 'numeric field' => ['{"1":"a"}', 'A page has no field "1".'];
        yield 'slug as a number' => ['{"slug":1,"title":"A","sections":[{"kind":"hero","headline":"New"}]}', 'The slug of a page is a string.'];
        yield 'title missing' => ['{"slug":"a","sections":[{"kind":"hero","headline":"New"}]}', 'The title of a page is a string.'];
        yield 'description as a number' => ['{"slug":"a","title":"A","description":1,"sections":[{"kind":"hero","headline":"New"}]}', 'The description of a page is a string.'];
        yield 'after expiry as a number' => ['{"slug":"a","title":"A","afterExpiry":1,"sections":[{"kind":"hero","headline":"New"}]}', 'The address an expired page sends to is a string.'];
        yield 'campaign as a number' => ['{"slug":"a","title":"A","campaign":1,"sections":[{"kind":"hero","headline":"New"}]}', 'The campaign of a page is a string.'];
        yield 'noindex as a string' => ['{"slug":"a","title":"A","noindex":"yes","sections":[{"kind":"hero","headline":"New"}]}', 'The noindex of a page is true or false.'];
        yield 'section as a list' => [$page('["hero"]'), 'A section has a kind among hero, proof, benefits, call-to-action, faq, form.'];
        yield 'section without kind' => [$page('{"headline":"New"}'), 'A section has a kind among hero, proof, benefits, call-to-action, faq, form.'];
        yield 'kind as a number' => [$page('{"kind":1}'), 'A section has a kind among hero, proof, benefits, call-to-action, faq, form.'];
        yield 'unknown kind' => [$page('{"kind":"carousel"}'), 'A section has a kind among hero, proof, benefits, call-to-action, faq, form.'];
        yield 'hero field' => [$page('{"kind":"hero","headline":"New","style":"x"}'), 'A hero has no field "style".'];
        yield 'headline missing' => [$page('{"kind":"hero"}'), 'The headline of a hero is a string.'];
        yield 'lead as a number' => [$page('{"kind":"hero","headline":"New","lead":1}'), 'The lead of a hero is a string.'];
        yield 'action as a string' => [$page('{"kind":"hero","headline":"New","action":"/go"}'), 'An action is an object.'];
        yield 'action field' => [$page('{"kind":"hero","headline":"New","action":{"label":"Go","href":"/","target":"_blank"}}'), 'An action has no field "target".'];
        yield 'action label' => [$page('{"kind":"hero","headline":"New","action":{"href":"/"}}'), 'The label of an action is a string.'];
        yield 'action address' => [$page('{"kind":"hero","headline":"New","action":{"label":"Go"}}'), 'The address of an action is a string.'];
        yield 'image as a string' => [$page('{"kind":"hero","headline":"New","image":"/a.jpg"}'), 'An image is an object.'];
        yield 'image field' => [$page('{"kind":"hero","headline":"New","image":{"src":"/a.jpg","alt":"","style":"x"}}'), 'An image has no field "style".'];
        yield 'image address' => [$page('{"kind":"hero","headline":"New","image":{"alt":""}}'), 'The address of an image is a string.'];
        yield 'image alternative' => [$page('{"kind":"hero","headline":"New","image":{"src":"/a.jpg"}}'), 'The text alternative of an image is a string.'];
        yield 'image width' => [$page('{"kind":"hero","headline":"New","image":{"src":"/a.jpg","alt":"","width":"10"}}'), 'The width of an image is a whole number.'];
        yield 'image height' => [$page('{"kind":"hero","headline":"New","image":{"src":"/a.jpg","alt":"","height":1.5}}'), 'The height of an image is a whole number.'];
        yield 'proof field' => [$page('{"kind":"proof","testimonials":[],"stars":5}'), 'A proof section has no field "stars".'];
        yield 'testimonials missing' => [$page('{"kind":"proof"}'), 'The testimonials of a proof section are a list.'];
        yield 'too many testimonials' => [$page('{"kind":"proof","testimonials":[{},{},{}]}'), 'The testimonials of a proof section are at most 2.'];
        yield 'testimonial as a string' => [$page('{"kind":"proof","testimonials":["Great"]}'), 'A testimonial is an object.'];
        yield 'testimonial field' => [$page('{"kind":"proof","testimonials":[{"quote":"A","author":"B","photo":"/a.jpg"}]}'), 'A testimonial has no field "photo".'];
        yield 'quote' => [$page('{"kind":"proof","testimonials":[{"author":"B"}]}'), 'The quote of a testimonial is a string.'];
        yield 'author' => [$page('{"kind":"proof","testimonials":[{"quote":"A"}]}'), 'The author of a testimonial is a string.'];
        yield 'role' => [$page('{"kind":"proof","testimonials":[{"quote":"A","author":"B","role":1}]}'), 'The role of a testimonial author is a string.'];
        yield 'proof title' => [$page('{"kind":"proof","title":1,"testimonials":[{"quote":"A","author":"B"}]}'), 'The title of a proof section is a string.'];
        yield 'empty proof' => [$page('{"kind":"proof","testimonials":[]}'), 'A proof section holds at least one testimonial.'];
        yield 'benefits field' => [$page('{"kind":"benefits","benefits":[],"columns":3}'), 'A benefits section has no field "columns".'];
        yield 'benefits missing' => [$page('{"kind":"benefits"}'), 'The benefits of a benefits section are a list.'];
        yield 'too many benefits' => [$page('{"kind":"benefits","benefits":[{},{},{}]}'), 'The benefits of a benefits section are at most 2.'];
        yield 'benefit field' => [$page('{"kind":"benefits","benefits":[{"title":"A","icon":"x"}]}'), 'A benefit has no field "icon".'];
        yield 'benefit title' => [$page('{"kind":"benefits","benefits":[{"text":"A"}]}'), 'The title of a benefit is a string.'];
        yield 'benefit text' => [$page('{"kind":"benefits","benefits":[{"title":"A","text":1}]}'), 'The text of a benefit is a string.'];
        yield 'benefits title' => [$page('{"kind":"benefits","title":1,"benefits":[{"title":"A"}]}'), 'The title of a benefits section is a string.'];
        yield 'call to action field' => [$page('{"kind":"call-to-action","action":{"label":"Go","href":"/"},"color":"red"}'), 'A call to action has no field "color".'];
        yield 'call to action without action' => [$page('{"kind":"call-to-action"}'), 'An action is an object.'];
        yield 'call to action title' => [$page('{"kind":"call-to-action","title":1,"action":{"label":"Go","href":"/"}}'), 'The title of a call to action is a string.'];
        yield 'call to action note' => [$page('{"kind":"call-to-action","note":1,"action":{"label":"Go","href":"/"}}'), 'The note of a call to action is a string.'];
        yield 'questions field' => [$page('{"kind":"faq","questions":[],"open":true}'), 'A questions section has no field "open".'];
        yield 'questions missing' => [$page('{"kind":"faq"}'), 'The questions of a questions section are a list.'];
        yield 'too many questions' => [$page('{"kind":"faq","questions":[{},{},{}]}'), 'The questions of a questions section are at most 2.'];
        yield 'question field' => [$page('{"kind":"faq","questions":[{"question":"A","answer":"B","open":true}]}'), 'A question has no field "open".'];
        yield 'question' => [$page('{"kind":"faq","questions":[{"answer":"B"}]}'), 'A question is a string.'];
        yield 'answer' => [$page('{"kind":"faq","questions":[{"question":"A"}]}'), 'The answer to a question is a string.'];
        yield 'questions title' => [$page('{"kind":"faq","title":1,"questions":[{"question":"A","answer":"B"}]}'), 'The title of a questions section is a string.'];
        yield 'form field' => [$page('{"kind":"form","form":"signup","fields":[]}'), 'A form section has no field "fields".'];
        yield 'form handle' => [$page('{"kind":"form"}'), 'The handle of a form is a string.'];
        yield 'form title' => [$page('{"kind":"form","form":"signup","title":1}'), 'The title of a form section is a string.'];
    }
}

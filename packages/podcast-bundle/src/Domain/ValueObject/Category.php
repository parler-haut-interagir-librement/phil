<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\ValueObject;

use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;

/**
 * A category of the Apple Podcasts directory, with one of its subcategories or none. Their names stay in English in the
 * feed, whatever its language: the directories translate them.
 */
final readonly class Category
{
    /**
     * The categories, each with its subcategories.
     *
     * @var array<string, list<string>>
     */
    public const array ALL = [
        'Arts' => ['Books', 'Design', 'Fashion & Beauty', 'Food', 'Performing Arts', 'Visual Arts'],
        'Business' => ['Careers', 'Entrepreneurship', 'Investing', 'Management', 'Marketing', 'Non-Profit'],
        'Comedy' => ['Comedy Interviews', 'Improv', 'Stand-Up'],
        'Education' => ['Courses', 'How To', 'Language Learning', 'Self-Improvement'],
        'Fiction' => ['Comedy Fiction', 'Drama', 'Science Fiction'],
        'Government' => [],
        'Health & Fitness' => ['Alternative Health', 'Fitness', 'Medicine', 'Mental Health', 'Nutrition', 'Sexuality'],
        'History' => [],
        'Kids & Family' => ['Education for Kids', 'Parenting', 'Pets & Animals', 'Stories for Kids'],
        'Leisure' => ['Animation & Manga', 'Automotive', 'Aviation', 'Crafts', 'Games', 'Hobbies', 'Home & Garden', 'Video Games'],
        'Music' => ['Music Commentary', 'Music History', 'Music Interviews'],
        'News' => ['Business News', 'Daily News', 'Entertainment News', 'News Commentary', 'Politics', 'Sports News', 'Tech News'],
        'Religion & Spirituality' => ['Buddhism', 'Christianity', 'Hinduism', 'Islam', 'Judaism', 'Religion', 'Spirituality'],
        'Science' => ['Astronomy', 'Chemistry', 'Earth Sciences', 'Life Sciences', 'Mathematics', 'Natural Sciences', 'Nature', 'Physics', 'Social Sciences'],
        'Society & Culture' => ['Documentary', 'Personal Journals', 'Philosophy', 'Places & Travel', 'Relationships'],
        'Sports' => ['Baseball', 'Basketball', 'Cricket', 'Fantasy Sports', 'Football', 'Golf', 'Hockey', 'Rugby', 'Running', 'Soccer', 'Swimming', 'Tennis', 'Volleyball', 'Wilderness', 'Wrestling'],
        'Technology' => [],
        'True Crime' => [],
        'TV & Film' => ['After Shows', 'Film History', 'Film Interviews', 'Film Reviews', 'TV Reviews'],
    ];

    /**
     * @throws InputRefused when the directory has no such category
     */
    public function __construct(
        public string $name,
        public ?string $subcategory = null,
    ) {
        if (!isset(self::ALL[$name]) || (null !== $subcategory && !\in_array($subcategory, self::ALL[$name], true))) {
            throw InputRefused::because(Refusal::Category);
        }
    }
}

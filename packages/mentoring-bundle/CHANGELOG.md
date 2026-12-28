# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/mentoring-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- The export of a participant gives their meetings, the time an agreement sets between two, and the day it ends.
- The mentorships of the export have an identifier, by which its meetings and its notes name theirs: a note did not say
  which mentorship it was about.

### Changed

- **Break**: `MentorshipRepositoryInterface` and `MeetingRepositoryInterface` gain `involving()`: a store of your own
  implements them.
- The mentorships of the export come in the order they were proposed, the oldest first.
- The erasure report says that the meetings survive, with the closed mentorships they belong to.

### Fixed

- The erasure of a participant withdraws every live mentorship, and their export gives every mentorship. Both read the
  1,000 proposed last, closed ones included: an older one still active was missing from the export and stayed active
  after the erasure, however often it was asked again.

## 0.2.0-alpha - 2026-12-26

### Added

- With `phil/privacy-bundle` 0.6.4 or later installed, `MentoringPrivacy` joins the requests of a person: the export of
  their profiles, of their mentorships without the other person's name and of the notes they wrote, and their erasure,
  which reports that the closed mentorships survive. `Mentoring::export()` gives the same data to an application without
  it.

### Changed

- **Break**: `NoteRepositoryInterface` gains `writtenBy()`: a store of your own implements it.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.1.0-alpha - 2026-11-29

### Added

- `Program`, `Profile`, `Mentorship`, `Meeting` and `Note`, mapped by attributes in Doctrine, moments in UTC; people
  are identifiers, never e-mail addresses.
- Profiles per role and program: topics, languages and a mentor's capacity, normalized and bounded; a closed profile is
  neither suggested nor proposed.
- `Matcher` and `Suggestion`: mentors ranked by shared topics, then load, then identifier, with the shared criteria as
  the reasons; at most 1,000 candidates read.
- `Mentoring::propose()` under the mentee's then the mentor's profile lock: a mentor's capacity and one mentorship per
  mentee and program kept, a pair proposed twice given back; `MentoringRefused` with a `RefusalReason`.
- Acceptance by both people, decline, an agreement of goals, frequency and end, goals reached, meetings recorded and
  the next one due.
- Notes private by default or shared, read through a query that leaves out the other person's private notes.
- Completion, withdrawal, and `forget()`, which withdraws a person's live mentorships and removes their notes and
  profiles.
- Events carrying identifiers only, from `MentorshipProposed` to `MentorshipWithdrawn`.
- The options `max_mentees` and `max_suggestions`, the Flex recipe, and the benchmark of a suggestion at its bound.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

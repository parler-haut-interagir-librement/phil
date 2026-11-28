# Repairs

Drawing again after a withdrawal would give everybody a new name, after some have already bought a gift. `Repairer`
changes as few gifts as the rules allow and names the givers concerned in `Repair::changedGivers`, in byte order: only
those people need to learn a new name.

## A withdrawal

`Repairer::withdraw($draw, $participant, $rules, $policy)` removes one participant. Call the person who gave to them
the giver, and the person they gave to the receiver. The first of these that the rules allow is applied:

| Step | Change | Givers told |
|---|---|---|
| 1 | The giver gives to the receiver. | the giver |
| 2 | When the two gave to each other, the giver, left alone, slips between another giver and that giver's receiver. | the giver and that other giver |
| 3 | Another participant moves between the giver and the receiver; that participant's own giver takes their former receiver. | the giver, the participant moved and their former giver |
| 4 | Unless the policy is `SingleCycle`, the giver and another giver swap receivers. | the giver and that other giver |

Steps 1 and 3 keep the number of loops, so a single loop stays single; step 2 joins the giver left alone to another
loop; step 4 joins or splits loops. Candidates are tried in a shuffled order, from the randomizer given or the
system's secure source, so the repair says nothing about the rest of the draw. When no step applies, or when fewer than
three participants were in the draw, `NoValidDraw::noRepair()` names the participant and the organizer draws again.

## A late arrival

`Repairer::join($draw, $participant, $rules)` slips the new participant between a giver and that giver's receiver,
where the rules allow both gifts. The arrival and that giver are told; the number of loops does not change. A draw
already holding 1,000 participants takes nobody else, and an identifier already in the draw is refused with
`InvalidInput`.

## The rules during repairs

Pass the same rules as for the draw. A repair checks only the gifts it creates: a rule added after the draw that an
untouched gift breaks is not enforced by a repair, and needs a new draw.

<?php

namespace Database\Seeders;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;

class EditorialSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::whereAdmin(true)->firstOrFail();
        foreach ([
            ['podcast-clips-that-stand-alone', 'How to cut a podcast answer that makes sense on its own', 'Interviews', 'A practical listening test for deciding when a short needs the question, where to start the answer and how to keep the speaker’s meaning intact.', 'voice.webp', 'Podcast host speaking into a studio microphone', <<<'ARTICLE'
An interview guest says, “That saved us three weeks.” It sounds like a strong opening until you hear it without the question. What changed? Who saved the time? A listener who joins halfway through an episode already has the answers. A viewer scrolling into your clip has neither.

## Find the first concrete sentence

Play the answer and write down the first line that names both the subject and the action. Imagine the guest goes on to say, “We stopped building a custom demo for every sales call.” That is a useful opening. It introduces a decision and gives the viewer something specific to think about.

If the answer never names the decision, keep the interviewer’s question. You may need a longer duration range to fit it. A clean forty-second exchange can feel much shorter than twenty seconds spent guessing what the speaker means.

## Map the exchange before you export

Consider a sample recording. At 08:10 the host asks how the team shortened its sales cycle. At 08:16 the guest says, “That saved us three weeks.” At 08:20 the guest explains the demo change. At 08:36 they add that they still build demos for complex accounts.

A cut from 08:20 to 08:42 keeps the decision and its exception. A cut from 08:16 to 08:34 sounds more dramatic, but the listener misses both the reference and the limit. If the three-week result matters to the story, try the longer exchange beginning with the question.

## Listen without looking

Turn away from the preview and play it once. Notice the first word, the last word and every reference to something outside the clip. A clipped consonant or a sentence that ends on “because” is usually more distracting than a short pause. Listen for laughter that covers the next line, especially when the host and guest share a microphone.

## Compare against the original

Replay the ten seconds before and after the selection. Does the guest qualify the claim, correct a number or reveal that the statement was a joke? Keep any detail that changes the meaning. If no candidate preserves that context, choose a different moment. A high clip score is a starting point for listening, not an editorial decision.
ARTICLE],
            ['film-wide-for-vertical-crops', 'Shoot wide footage that survives a vertical crop', 'Framing', 'Use a simple framing calculation and a short rehearsal to keep faces, gestures and demonstrations inside a vertical edit.', 'frame.webp', 'Videographer framing a mountain landscape', <<<'ARTICLE'
A person can look perfectly centered in a landscape interview and still lose both hands in the vertical version. The problem often appears only when the subject starts explaining something. Before you record a long session, check the widest gesture you expect to see.

## Draw the crop on paper

Start with a 1920 by 1080 frame. To use its full height in a 9:16 composition, multiply 1080 by 9 and divide by 16. The answer is about 608 pixels of width. With a center crop, the visible region runs roughly from horizontal pixel 656 to 1264.

That is less than a third of the original width. A higher resolution recording gives you more detail, but the same proportions still apply. Moving the camera back changes how much of the subject fits. Increasing resolution alone does not.

## Rehearse the movement

Record fifteen seconds while the presenter reaches for the product, turns it toward the lens and sets it down. Preview a vertical crop. Pause at the furthest reach. If the product leaves the frame, move its starting position closer to the presenter or step back and repeat the test.

For an outdoor sequence, ask the subject to walk toward the camera once and then cross the frame. Compare the two clips. A forward approach often holds the subject in view longer. A sideways pass can still work if the important action happens at the center.

## Plan for two speakers

A wide two-person shot often puts the gap between the speakers in the center. If you can record separate angles, frame each person individually and keep the wide shot for the full conversation. With one camera, try a tighter seating arrangement and check the composition while both people lean back.

## Inspect the actual output

Open the vertical preview at phone size. Look at the top of the head, the hands and any text the viewer needs to read. Leave room for the destination app’s controls. If an essential detail falls outside the frame, choose another angle or use a manual editor to reframe that section before clipping.
ARTICLE],
            ['audio-check-before-publishing', 'A three-pass audio check before you publish', 'Sound', 'Catch missing syllables, abrupt music cuts and uneven speech with three quick listening passes on headphones and a phone.', 'sound.webp', 'Headphones and a field recorder on a lime surface', <<<'ARTICLE'
A short can look finished while the sound still gives away the cut. The first syllable is missing, the music stops halfway through a beat, or a loud intro makes the speaker seem distant. Give each of those problems its own listening pass.

## Pass one — the edges

Use headphones. Play the opening two seconds, then replay the end. Listen for a breath that starts halfway through, a missing consonant or the tail of a word from the previous sentence. At the end, wait for the sound to settle. A sentence may finish before its room echo disappears.

Try saying the first phrase out loud. If you have to guess the opening word, go back to the source and compare. Pick another candidate with a little more room around the sentence, or trim the original in an audio editor before starting a new project.

## Pass two — the transitions

Play the clip with the saved intro and outro included. Keep your hand away from the volume control. If you feel the urge to turn the intro down and the first line up, listen to the branding file separately. Adjust its level in your editor and replace the saved version. That single change can improve every clip in the next batch.

With background music, check whether the rhythm resolves before the cut. A hard stop can work at the end of a musical phrase. In the middle of a held note it can sound like a playback failure. Make sure you have permission to use the recording in every destination.

## Pass three — the phone speaker

Download one finished MP4 and listen on the device your viewers are likely to use. Small speakers can make voices harder to distinguish from a busy backing track. Listen at a comfortable setting and see if you can repeat the main point without looking at the screen.

Check the exported file even when the preview sounded good. Play it from the beginning, seek to the middle and watch the speaker’s mouth as the last sentence finishes. If one file passes all three checks, use those settings for the rest of the batch. Keep the originals until you have opened every download.
ARTICLE],
        ] as $i => [$slug,$title,$topic,$excerpt,$cover,$alt,$body]) {
            Post::firstOrCreate(compact('slug'), compact('title', 'topic', 'excerpt', 'cover', 'alt', 'body') + ['user_id' => $admin->id, 'published_at' => now()->subSeconds($i)]);
        }
    }
}

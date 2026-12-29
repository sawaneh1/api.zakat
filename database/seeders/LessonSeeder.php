<?php

namespace Database\Seeders;

use App\Models\Lesson;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Starter Zakat education content so the web/mobile apps have real lessons and
 * FAQs to display out of the box. Admins can edit or add to these via the API.
 */
class LessonSeeder extends Seeder
{
    public function run(): void
    {
        $author = User::query()->where('role', User::ROLE_SUPER_ADMIN)->first();

        foreach ($this->lessons() as $position => $data) {
            $faqs = $data['faqs'] ?? [];
            unset($data['faqs']);

            /** @var Lesson $lesson */
            $lesson = Lesson::query()->updateOrCreate(
                ['slug' => $data['slug']],
                array_merge($data, [
                    'is_published' => true,
                    'position' => $position,
                    'published_at' => now(),
                    'author_id' => $author?->id,
                ]),
            );

            $lesson->faqs()->delete();
            foreach ($faqs as $i => $faq) {
                $lesson->faqs()->create($faq + ['position' => $i, 'is_published' => true]);
            }
        }

        $this->seedStandaloneFaqs();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lessons(): array
    {
        return [
            [
                'slug' => 'what-is-zakat',
                'category' => Lesson::CATEGORY_BASICS,
                'title' => 'What is Zakat?',
                'excerpt' => 'Zakat is the third pillar of Islam — an obligatory annual charity on qualifying wealth.',
                'body' => <<<'MD'
                    **Zakat** is one of the five pillars of Islam. It is an obligatory act of
                    worship in which a Muslim who owns wealth above a minimum threshold (the
                    **Nisab**) gives a fixed share of it to those in need each lunar year.

                    Zakat purifies wealth, redistributes it to the poor and needy, and is a
                    right the eligible have over the wealth of the well-off — not a favour.

                    ## Who must pay?
                    Every adult Muslim of sound mind whose net qualifying wealth has met or
                    exceeded the Nisab and has been held for one full lunar year (*hawl*).

                    ## What is it charged on?
                    Cash and savings, gold and silver, business/trade goods, investments, and
                    — with their own rules — farm produce and grazing livestock. Everyday
                    personal items (your home, car, clothes, tools) are **not** subject to Zakat.
                    MD,
                'notes' => 'Zakat differs from Sadaqah (voluntary charity), which has no threshold and no fixed rate.',
                'faqs' => [
                    ['question' => 'Is Zakat the same as Sadaqah?', 'answer' => 'No. Zakat is obligatory and calculated against the Nisab at a fixed rate. Sadaqah is voluntary, any amount, any time.'],
                    ['question' => 'How often is Zakat paid?', 'answer' => 'Once every lunar year (hawl) on wealth that has met the Nisab for that whole year. Crops are an exception — their Zakat is due at each harvest.'],
                ],
            ],
            [
                'slug' => 'understanding-nisab',
                'category' => Lesson::CATEGORY_NISAB,
                'title' => 'Understanding the Nisab',
                'excerpt' => 'The Nisab is the minimum wealth you must own before Zakat becomes due.',
                'body' => <<<'MD'
                    The **Nisab** is the minimum amount of wealth a person must own before Zakat
                    is obligatory. It is based on the value of **87.48 g of gold** or
                    **612.36 g of silver**. The Nisab is the **lower** of these two values, so
                    that more people become eligible to give and more charity reaches the needy.

                    Because gold and silver prices change, the Council keeps the Nisab up to
                    date. In MyZakat, the calculator always uses the **currently active** Nisab
                    for your currency, and every calculation you make is stamped with the exact
                    Nisab that was used — so your past records never change.

                    If your net wealth is **below** the Nisab, no Zakat is due.
                    MD,
                'faqs' => [
                    ['question' => 'Gold or silver Nisab — which is used?', 'answer' => 'MyZakat uses the lower of the two values (usually silver), which is the more cautious and charitable position.'],
                    ['question' => 'What if my wealth dips below the Nisab during the year?', 'answer' => 'The common view is that Zakat is due if you hold the Nisab at the start and end of the year; brief dips in between do not break the hawl.'],
                ],
            ],
            [
                'slug' => 'how-to-calculate-your-zakat',
                'category' => Lesson::CATEGORY_CALCULATION,
                'title' => 'How to Calculate Your Zakat',
                'excerpt' => 'Add up your zakatable wealth, subtract debts, and give 2.5% if you meet the Nisab.',
                'body' => <<<'MD'
                    For **monetary wealth**, Zakat is **2.5%** of your net zakatable assets:

                    1. Add up **cash & savings**, the value of your **gold & silver**,
                       **business/trade goods**, and **investments**.
                    2. **Subtract** immediate debts you owe.
                    3. If the result meets the Nisab, Zakat = **net × 2.5%**.

                    Other kinds of wealth have their own rules:
                    - **Crops** — 5%, 7.5%, or 10% at harvest, depending on irrigation.
                    - **Livestock** — paid in animals, on fixed threshold tables.

                    The MyZakat calculator handles all of these in one step and shows you a
                    breakdown per category plus a single total to pay.
                    MD,
                'faqs' => [
                    ['question' => 'What rate is monetary Zakat?', 'answer' => 'Two and a half percent (2.5%) of your net qualifying wealth.'],
                    ['question' => 'Do I subtract my debts?', 'answer' => 'Yes — immediate debts you owe are deducted before applying the rate.'],
                ],
            ],
            [
                'slug' => 'who-can-receive-zakat',
                'category' => Lesson::CATEGORY_RECIPIENTS,
                'title' => 'Who Can Receive Zakat',
                'excerpt' => 'The Qur’an names eight categories of people eligible to receive Zakat.',
                'body' => <<<'MD'
                    The Qur’an (9:60) names **eight categories** eligible for Zakat:

                    1. The poor (*al-fuqarā’*)
                    2. The needy (*al-masākīn*)
                    3. Those employed to administer Zakat
                    4. Those whose hearts are to be reconciled
                    5. To free those in bondage
                    6. Those in debt (*al-ghārimīn*)
                    7. In the cause of Allah (*fī sabīlillāh*)
                    8. The stranded traveller (*ibn as-sabīl*)

                    On MyZakat you can direct your Zakat to the **Council** (which distributes
                    it), to a verified **mosque campaign**, or to an individual **seeker’s**
                    campaign — or split it automatically across recipients.
                    MD,
                'notes' => 'Zakat cannot go to the undirected "general fund" — that option is for Sadaqah only.',
                'faqs' => [
                    ['question' => 'Can I give Zakat to a mosque building fund?', 'answer' => 'Scholars differ. On MyZakat, a campaign marks whether it accepts Zakat; if it does not, choose it for Sadaqah instead.'],
                    ['question' => 'Can Zakat go to the general fund?', 'answer' => 'No. Only Sadaqah may be given to the undirected general fund. Zakat must go to an eligible recipient.'],
                ],
            ],
            [
                'slug' => 'zakat-on-livestock',
                'category' => Lesson::CATEGORY_LIVESTOCK,
                'title' => 'Zakat on Livestock',
                'excerpt' => 'Grazing camels, cattle, and sheep/goats are subject to Zakat on fixed tables.',
                'body' => <<<'MD'
                    Zakat is due on **grazing** (sā’ima) livestock that a person has owned for a
                    full year: **camels, cattle, and sheep/goats**. It is traditionally paid
                    **in kind** (in animals), on fixed threshold tables.

                    - **Sheep/goats** — none below 40; 40–120 → 1 sheep; 121–200 → 2; 201–300 → 3;
                      then +1 per additional 100.
                    - **Cattle** — none below 30; 30 → one 1-year-old; 40 → one 2-year-old; larger
                      herds combine these per 30 and per 40.
                    - **Camels** — none below 5; 5–24 are paid in sheep (1 per 5); from 25 the
                      Zakat is a she-camel of increasing age.

                    MyZakat tells you exactly which animals you owe, and — if you enter a
                    per-head value — an estimated cash equivalent so you can give through the app.
                    MD,
                'faqs' => [
                    ['question' => 'Do work animals count?', 'answer' => 'No. Only grazing animals kept for growth/produce are subject to livestock Zakat, not animals used for work.'],
                    ['question' => 'Can I pay livestock Zakat in cash?', 'answer' => 'The obligation is in animals, but MyZakat can show an estimated cash equivalent if you provide a per-head value.'],
                ],
            ],
            [
                'slug' => 'zakat-on-crops-ushr',
                'category' => Lesson::CATEGORY_AGRICULTURE,
                'title' => 'Zakat on Crops (Ushr)',
                'excerpt' => 'Farm produce is charged 5%, 7.5%, or 10% at harvest, based on how it was watered.',
                'body' => <<<'MD'
                    **Ushr** is the Zakat on agricultural produce. Unlike monetary Zakat, it is
                    due **at harvest**, not after a year, and the rate depends on irrigation:

                    - **10%** — crops watered naturally (rain, rivers, springs).
                    - **5%** — crops watered artificially at a cost (pumps, bought water).
                    - **7.5%** — a mix of both.

                    The threshold (Nisab) is about **653 kg** of the crop (5 wasq). Below that,
                    no Ushr is due (in the majority view).
                    MD,
                'faqs' => [
                    ['question' => 'Why is rain-fed produce charged more?', 'answer' => 'Because it costs the farmer less effort and expense, so a larger share (10%) is given. Costly irrigation is charged half (5%).'],
                    ['question' => 'When is crop Zakat paid?', 'answer' => 'At each harvest, not on a yearly cycle.'],
                ],
            ],
        ];
    }

    private function seedStandaloneFaqs(): void
    {
        // A general FAQ not tied to any lesson (lesson_id stays null).
        $general = [
            ['question' => 'Do I need an account to pay Zakat?', 'answer' => 'No. You can calculate and give as a guest. An account simply adds history, receipts, and recurring giving.'],
            ['question' => 'Can I give anonymously?', 'answer' => 'Yes. Choose anonymous and your name is never stored or shown — not even to the campaign owner.'],
            ['question' => 'How do I get a receipt as a guest?', 'answer' => 'Every donation returns a secure receipt link you can save; registered users also see receipts in their history.'],
        ];

        foreach ($general as $i => $faq) {
            \App\Models\LessonFaq::query()->updateOrCreate(
                ['lesson_id' => null, 'question' => $faq['question']],
                ['answer' => $faq['answer'], 'is_published' => true, 'position' => $i],
            );
        }
    }
}

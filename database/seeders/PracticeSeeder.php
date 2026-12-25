<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Sample practice tests for local review and tests only. Real tests, audio and answers must come from Sara. */
class PracticeSeeder extends Seeder
{
    /** Set by academy:demo-content to add the labelled samples on a server too. */
    public bool $force = false;

    public function run(): void
    {
        if ((! $this->force && ! app()->environment(['local', 'testing'])) || DB::table('practice_tests')->exists()) {
            return;
        }
        $title = fn (string $ar, string $en, string $fr, string $es, string $body = '', string $answer = '') => json_encode(['ar' => ['title' => $ar, 'body' => $body, 'answer' => $answer], 'en' => ['title' => $en, 'body' => $body, 'answer' => $answer], 'fr' => ['title' => $fr, 'body' => $body, 'answer' => $answer], 'es' => ['title' => $es, 'body' => $body, 'answer' => $answer]], JSON_UNESCAPED_UNICODE);
        $passage = "Exemple de démonstration — contenu à remplacer par Sara.\n\nMarie habite à Montréal depuis deux ans. Chaque matin, elle prend le métro pour aller au travail. Le week-end, elle suit un cours de français pour préparer son examen d’immigration. Elle aimerait obtenir sa résidence permanente l’année prochaine.";
        $tests = [
            ['reading', null, 10, $title('قراءة · نص قصير (تجريبي)', 'Reading · short text (sample)', 'Compréhension écrite · texte court (exemple)', 'Comprensión escrita · texto corto (ejemplo)', $passage), [
                ['Depuis combien de temps Marie habite-t-elle à Montréal ?', ['Six mois', 'Un an', 'Deux ans', 'Cinq ans'], 'C'],
                ['Comment va-t-elle au travail ?', ['En voiture', 'En métro', 'À vélo', 'À pied'], 'B'],
                ['Pourquoi suit-elle un cours de français ?', ['Pour voyager', 'Pour son travail', 'Pour préparer un examen', 'Pour aider ses enfants'], 'C'],
            ]],
            ['listening', null, 10, $title('استماع · رسالة صوتية (تجريبي)', 'Listening · voice message (sample)', 'Compréhension orale · message vocal (exemple)', 'Comprensión oral · mensaje de voz (ejemplo)', 'Écoutez le document puis répondez aux questions.'), [
                ['Qui laisse le message ?', ['Un médecin', 'Une collègue', 'Un voisin', 'Un professeur'], 'B'],
            ]],
            ['writing', null, 30, $title('كتابة · رسالة إلى صديق (تجريبي)', 'Writing · message to a friend (sample)', 'Expression écrite · message à un ami (exemple)', 'Expresión escrita · mensaje a un amigo (ejemplo)', "Exemple de démonstration.\n\nVous venez d’arriver au Canada. Écrivez un message à un ami pour lui raconter votre première semaine (60 à 120 mots).", "Salut Karim,\nMe voici enfin à Montréal ! La première semaine a été intense : j’ai ouvert un compte bancaire, trouvé un petit appartement près du métro et commencé à chercher du travail. Il fait déjà froid, mais les gens sont très accueillants. Le week-end, j’ai visité le Vieux-Port. Et toi, comment vas-tu ?\nÀ bientôt,\nSara")],
            ['speaking', 2, 5, $title('تحدث · قدّم نفسك (تجريبي)', 'Speaking · introduce yourself (sample)', 'Expression orale · présentez-vous (exemple)', 'Expresión oral · preséntate (ejemplo)', "Exemple de démonstration.\n\nPrésentez-vous pendant deux minutes : votre parcours, votre travail et votre projet au Canada.", "Bonjour, je m’appelle Sara. Je suis professeure de français depuis plusieurs années. J’aime aider mes élèves à atteindre leurs objectifs. Mon projet est de continuer à enseigner en ligne et d’accompagner des candidats au Canada.")],
        ];
        foreach ($tests as $i => $test) {
            [$skill, $level, $minutes, $translations] = $test;
            $questions = $test[4] ?? [];
            $id = DB::table('practice_tests')->insertGetId(['skill' => $skill, 'level_id' => $level, 'translations' => $translations, 'duration_minutes' => $minutes, 'active' => $skill !== 'listening', 'sort_order' => $i, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($questions as $n => [$q, $options, $correct]) {
                $t = ['title' => $q, 'A' => $options[0], 'B' => $options[1], 'C' => $options[2], 'D' => $options[3]];
                DB::table('practice_questions')->insert(['test_id' => $id, 'translations' => json_encode(['ar' => $t, 'en' => $t, 'fr' => $t, 'es' => $t], JSON_UNESCAPED_UNICODE), 'correct_answer' => $correct, 'points' => 1, 'sort_order' => $n, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}

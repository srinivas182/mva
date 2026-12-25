<?php

namespace Database\Seeders;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Pattern;
use App\Models\Question;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * Sprint 19C: demo Chemistry and Biology chapters in the full pack shape (questions L1–L5 with the
 * tempting reason behind every wrong option, worked steps, and a topic pack), so the walkthrough can
 * cover a mini mock and the packs across subjects. Everything is marked as demo content.
 */
class DemoChaptersSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->chapters() as $c) {
            $unit = Unit::query()->whereHas('subject', fn ($s) => $s->where('name', $c['subject']))->where('title', 'like', $c['unit_like'])->first();
            if (! $unit) {
                $this->command?->warn("No {$c['subject']} chapter like {$c['unit_like']}: import the syllabus first.");

                continue;
            }
            $group = TopicGroup::query()->firstOrCreate(['subject' => $c['subject'], 'title' => $c['topic']]);
            $topic = Topic::query()->firstOrCreate(['unit_id' => $unit->id, 'title' => $c['topic']], ['position' => 99, 'topic_group_id' => $group->id]);
            $topic->topic_group_id ?: $topic->update(['topic_group_id' => $group->id]);
            $patterns = [];
            foreach ($c['patterns'] as $code => [$name, $description, $times]) {
                $patterns[$code] = Pattern::query()->updateOrCreate(['topic_id' => $topic->id, 'code' => $code], [
                    'name' => $name, 'description' => $description, 'seen_in_past_papers' => $times > 0, 'past_frequency' => $times, 'source' => 'demo', 'is_active' => true,
                ])->id;
            }
            Question::query()->where('topic_id', $topic->id)->where('source', 'demo')->delete();
            foreach ($c['questions'] as [$level, $code, $stem, $right, $wrong, $solution, $concept]) {
                $options = [['label' => 'A', 'text' => $right, 'is_correct' => true, 'why_tempting' => null]];
                foreach (array_keys($wrong) as $i => $text) {
                    $options[] = ['label' => chr(66 + $i), 'text' => $text, 'is_correct' => false, 'why_tempting' => $wrong[$text]];
                }
                // Rotate so the right answer is not always A.
                $shift = crc32($stem) % 4;
                $options = array_merge(array_slice($options, $shift), array_slice($options, 0, $shift));
                foreach ($options as $k => &$o) {
                    $o['label'] = chr(65 + $k);
                }
                unset($o);
                Question::query()->create([
                    'topic_id' => $topic->id, 'pattern_id' => $patterns[$code], 'level' => $level, 'answer_type' => 'single', 'stem' => $stem, 'options' => $options,
                    'hints' => ["Think about: {$concept}.", $solution[0]], 'solution_steps' => $solution, 'concept' => $concept,
                    'estimated_seconds' => 30 + $level * 20, 'status' => ReviewStatus::Approved, 'source' => 'demo',
                ]);
            }
            // Sprint 20C: numerical-answer questions (JEE Main Section B), typed on the on-screen keypad.
            foreach ($c['numerical'] ?? [] as [$level, $code, $stem, $answer, $solution, $concept]) {
                Question::query()->create([
                    'topic_id' => $topic->id, 'pattern_id' => $patterns[$code], 'level' => $level, 'answer_type' => 'numerical', 'stem' => $stem, 'options' => null,
                    'numerical_answer' => $answer, 'tolerance' => 0, 'hints' => ["Think about: {$concept}.", $solution[0]], 'solution_steps' => $solution, 'concept' => $concept,
                    'estimated_seconds' => 60 + $level * 25, 'status' => ReviewStatus::Approved, 'source' => 'demo',
                ]);
            }
            ContentItem::query()->where('topic_id', $topic->id)->where('body->sample', true)->whereNot('type', ContentType::LessonScript)->delete();
            foreach ($c['pack'] as $type => $body) {
                ContentItem::query()->create(['topic_group_id' => $group->id, 'topic_id' => $topic->id, 'type' => ContentType::from($type), 'status' => ReviewStatus::Approved, 'body' => $body + ['sample' => true]]);
            }
            $this->command?->info("Demo {$c['subject']} ready in {$unit->title}: ".count($c['questions']).' questions.');
        }
    }

    private function chapters(): array
    {
        return [$this->chemistry(), $this->biology(), $this->maths()];
    }

    private function chemistry(): array
    {
        return [
            'subject' => 'Chemistry', 'unit_like' => '%basic concepts%', 'topic' => 'Mole concept and molar mass',
            'patterns' => [
                'moles' => ['Moles from mass', 'n = mass / molar mass', 6],
                'molar_mass' => ['Molar mass', 'Add the atomic masses', 4],
                'particles' => ['Number of particles', 'N = n × 6.022 × 10²³', 5],
                'stp_volume' => ['Gas volume at STP', '1 mol of gas = 22.4 L at STP', 3],
            ],
            'questions' => [
                [1, 'molar_mass', 'The molar mass of water (H₂O) is:', '18 g/mol', ['10 g/mol' => 'Counted H as 1 and O as 8 (the atomic number, not the mass).', '17 g/mol' => 'Counted only one hydrogen.', '16 g/mol' => 'That is oxygen alone.'], ['H₂O: 2 × 1 + 16 = 18 g/mol.'], 'Molar mass = sum of atomic masses'],
                [1, 'moles', 'How many moles are in 36 g of water?', '2 mol', ['0.5 mol' => 'Divided molar mass by mass (18/36) instead of mass by molar mass.', '36 mol' => 'Took grams as moles.', '18 mol' => 'Used the molar mass as the answer.'], ['n = 36 / 18 = 2 mol.'], 'n = mass / molar mass'],
                [1, 'particles', 'One mole of any substance contains how many particles?', '6.022 × 10²³', ['6.022 × 10⁻²³' => 'Wrong sign in the power: Avogadro number is huge, not tiny.', '22.4' => 'That is the volume (in L) of 1 mol of gas at STP.', '1.66 × 10⁻²⁴' => 'That is 1 u in grams.'], ['Avogadro number: 6.022 × 10²³ particles per mole.'], 'Avogadro number'],
                [2, 'molar_mass', 'The molar mass of CO₂ is:', '44 g/mol', ['28 g/mol' => 'Counted one oxygen only: that is CO.', '32 g/mol' => 'That is O₂.', '22 g/mol' => 'Halved it: confused with "22.4".'], ['CO₂: 12 + 2 × 16 = 44 g/mol.'], 'Molar mass = sum of atomic masses'],
                [2, 'moles', 'How many moles of NaOH are in 10 g of NaOH (Na = 23, O = 16, H = 1)?', '0.25 mol', ['4 mol' => 'Divided 40 by 10 (molar mass by mass).', '0.4 mol' => 'Used 25 as the molar mass.', '10 mol' => 'Took grams as moles.'], ['Molar mass of NaOH = 23 + 16 + 1 = 40 g/mol.', 'n = 10 / 40 = 0.25 mol.'], 'n = mass / molar mass'],
                [2, 'stp_volume', 'What volume does 2 mol of oxygen gas take up at STP?', '44.8 L', ['22.4 L' => 'That is for 1 mol, not 2.', '11.2 L' => 'Halved instead of doubled.', '32 L' => 'Used the molar mass of O₂ as a volume.'], ['1 mol of gas = 22.4 L at STP.', '2 mol = 2 × 22.4 = 44.8 L.'], 'Molar volume at STP = 22.4 L'],
                [3, 'particles', 'How many molecules are in 9 g of water?', '3.011 × 10²³', ['6.022 × 10²³' => 'Assumed 9 g is one mole.', '1.2044 × 10²⁴' => 'Doubled instead of halved: 9 g is half a mole.', '5.4 × 10²⁴' => 'Multiplied 9 by Avogadro number directly.'], ['n = 9 / 18 = 0.5 mol.', 'N = 0.5 × 6.022 × 10²³ = 3.011 × 10²³.'], 'N = n × Avogadro number'],
                [3, 'stp_volume', 'How many moles of a gas occupy 5.6 L at STP?', '0.25 mol', ['4 mol' => 'Divided 22.4 by 5.6 the wrong way round.', '0.5 mol' => 'Used 11.2 L as the molar volume.', '125 mol' => 'Multiplied 5.6 by 22.4.'], ['n = V / 22.4 = 5.6 / 22.4 = 0.25 mol.'], 'Molar volume at STP = 22.4 L'],
                [3, 'moles', 'Which has the most molecules: 2 g H₂, 16 g O₂, 14 g N₂ or 22 g CO₂?', '2 g H₂', ['16 g O₂' => 'Picked a larger mass; molecules depend on moles, not grams.', '22 g CO₂' => 'Largest mass: but 22 g of CO₂ is only 0.5 mol.', '14 g N₂' => '14 g of N₂ is 0.5 mol, half of the H₂.'], ['Moles: H₂ 2/2 = 1; O₂ 16/32 = 0.5; N₂ 14/28 = 0.5; CO₂ 22/44 = 0.5.', 'Most moles means most molecules: 2 g H₂.'], 'More moles = more molecules'],
                [4, 'particles', 'How many atoms are in 0.5 mol of NH₃?', '1.2044 × 10²⁴', ['3.011 × 10²³' => 'Counted molecules, not atoms.', '6.022 × 10²³' => 'Took 0.5 mol as one mole of atoms.', '9.033 × 10²³' => 'Counted 3 atoms per molecule instead of 4.'], ['Molecules = 0.5 × 6.022 × 10²³ = 3.011 × 10²³.', 'Each NH₃ has 4 atoms: 4 × 3.011 × 10²³ = 1.2044 × 10²⁴.'], 'Atoms = molecules × atoms per molecule'],
                [4, 'molar_mass', 'If 0.2 mol of a substance weighs 8 g, its molar mass is:', '40 g/mol', ['1.6 g/mol' => 'Multiplied 8 by 0.2.', '0.025 g/mol' => 'Divided moles by mass.', '80 g/mol' => 'Divided by 0.1 instead of 0.2.'], ['Molar mass = mass / n = 8 / 0.2 = 40 g/mol.'], 'Molar mass = mass / moles'],
                [5, 'stp_volume', '4.4 g of CO₂ is formed. What volume does it take up at STP?', '2.24 L', ['22.4 L' => 'Took 4.4 g as one mole.', '4.48 L' => 'Used 22 g/mol as the molar mass of CO₂.', '0.224 L' => 'Moved the decimal twice: 4.4 g is 0.1 mol.'], ['n = 4.4 / 44 = 0.1 mol.', 'V = 0.1 × 22.4 = 2.24 L.'], 'Mass → moles → volume'],
            ],
            'pack' => [
                'notes' => ['markdown' => "## The mole\nA **mole** is 6.022 × 10²³ particles: atoms, molecules or ions. This number is the **Avogadro number**.\n\n## From mass to moles\n- Molar mass = sum of the atomic masses, in g/mol\n- Moles: n = mass / molar mass\n- Particles: N = n × 6.022 × 10²³\n\n## Gases at STP\nOne mole of any gas takes up **22.4 L** at STP, so n = V / 22.4."],
                'key_formulas' => ['items' => ['n = mass / molar mass', 'N = n × 6.022 × 10²³', 'n = V / 22.4 L (gas at STP)']],
                'flashcards' => ['cards' => [['front' => 'Avogadro number', 'back' => '6.022 × 10²³ per mole'], ['front' => 'Molar volume at STP', 'back' => '22.4 L for 1 mol of any gas']]],
                'tips' => ['items' => ['Always go through moles: mass → moles → particles or volume.']],
                'traps' => ['items' => [['trap' => 'Atoms versus molecules', 'why_students_fall' => 'The question asks for atoms; you stop at molecules', 'how_to_avoid' => 'Multiply by the atoms in one molecule']]],
                'examiner_card' => ['what_gets_asked' => ['Moles from mass', 'Number of atoms in a given mass'], 'common_traps' => ['Atoms vs molecules'], 'time_savers' => ['Write mass → moles first']],
            ],
        ];
    }

    private function biology(): array
    {
        $q = [];
        $add = function (int $l, string $code, string $stem, string $right, array $wrong, string $sol, string $concept) use (&$q) {
            $q[] = [$l, $code, $stem, $right, $wrong, [$sol], $concept];
        };
        $add(1, 'organelle', 'The powerhouse of the cell is the:', 'Mitochondrion', ['Ribosome' => 'Ribosomes make proteins, not ATP.', 'Golgi body' => 'The Golgi packs and sends proteins.', 'Lysosome' => 'Lysosomes digest waste.'], 'Mitochondria make most of the cell\'s ATP by aerobic respiration.', 'Mitochondria and ATP');
        $add(1, 'organelle', 'Proteins are made on the:', 'Ribosomes', ['Lysosomes' => 'Lysosomes break things down.', 'Centrioles' => 'Centrioles help in cell division.', 'Vacuoles' => 'Vacuoles store water and wastes.'], 'Ribosomes join amino acids into proteins.', 'Ribosomes make proteins');
        $add(1, 'cell_types', 'Which of these has no nuclear membrane?', 'Bacterium', ['Amoeba' => 'Amoeba is a eukaryote with a nucleus.', 'Yeast' => 'Yeast is a eukaryotic fungus.', 'Onion peel cell' => 'Plant cells are eukaryotic.'], 'Bacteria are prokaryotes: their DNA lies in the cytoplasm (nucleoid).', 'Prokaryotes have no nuclear envelope');
        $add(1, 'membrane', 'The cell membrane is mainly made of:', 'Lipids and proteins', ['Cellulose' => 'Cellulose makes the plant cell wall, not the membrane.', 'Chitin' => 'Chitin is in fungal walls.', 'Only carbohydrates' => 'Carbohydrates are a small part, on the outer surface.'], 'The membrane is a lipid bilayer with proteins (fluid mosaic model).', 'Fluid mosaic model');
        $add(1, 'organelle', 'The organelle that carries out photosynthesis is the:', 'Chloroplast', ['Mitochondrion' => 'Mitochondria respire; they do not photosynthesise.', 'Nucleus' => 'The nucleus holds DNA.', 'Peroxisome' => 'Peroxisomes break down peroxides.'], 'Chloroplasts contain chlorophyll and trap light energy.', 'Chloroplasts and photosynthesis');
        $add(1, 'discovery', 'Who first saw and named cells?', 'Robert Hooke', ['Robert Brown' => 'Brown discovered the nucleus.', 'Schleiden' => 'Schleiden proposed cell theory for plants.', 'Virchow' => 'Virchow said cells come from cells.'], 'Robert Hooke saw cells in cork in 1665.', 'History of the cell');
        $add(2, 'discovery', '"Omnis cellula e cellula" (all cells arise from cells) was given by:', 'Rudolf Virchow', ['Schwann' => 'Schwann worked on animal cells and cell theory.', 'Hooke' => 'Hooke named cells.', 'Leeuwenhoek' => 'Leeuwenhoek first saw live cells.'], 'Virchow (1855) added that new cells come from existing cells.', 'Cell theory');
        $add(2, 'cell_types', 'Ribosomes in prokaryotes are of type:', '70S', ['80S' => '80S ribosomes are in the cytoplasm of eukaryotes.', '60S' => '60S is a subunit of 80S.', '50S' => '50S is only the large subunit of 70S.'], 'Prokaryotic ribosomes are 70S (50S + 30S).', '70S vs 80S ribosomes');
        $add(2, 'organelle', 'Which organelle is called the "suicide bag"?', 'Lysosome', ['Vacuole' => 'Vacuoles store; they are not the suicide bag.', 'Golgi body' => 'The Golgi makes lysosomes but is not one.', 'Peroxisome' => 'Peroxisomes have other enzymes.'], 'Lysosomes hold digestive enzymes that can break down the cell itself.', 'Lysosomes');
        $add(2, 'membrane', 'Water moving across a membrane from a dilute to a concentrated solution is:', 'Osmosis', ['Diffusion of solute' => 'That is the solute moving, not water.', 'Active transport' => 'Active transport needs energy and goes against the gradient.', 'Endocytosis' => 'Endocytosis takes in particles in vesicles.'], 'Osmosis is water moving through a semi-permeable membrane towards the higher solute concentration.', 'Osmosis');
        $add(2, 'nucleus', 'Ribosomal RNA is made in the:', 'Nucleolus', ['Centrosome' => 'Centrosomes organise spindles.', 'Nuclear pore' => 'Pores let RNA out; they do not make it.', 'Cytoplasm' => 'rRNA is made inside the nucleus.'], 'The nucleolus is the site of rRNA synthesis.', 'Nucleolus');
        $add(2, 'cell_types', 'A plant cell differs from an animal cell in having a:', 'Cell wall', ['Cell membrane' => 'Both have a cell membrane.', 'Nucleus' => 'Both have a nucleus.', 'Mitochondria' => 'Both have mitochondria.'], 'Plant cells have a cellulose cell wall; animal cells do not.', 'Plant vs animal cells');
        $add(3, 'organelle', 'Which organelles have their own DNA?', 'Mitochondria and chloroplasts', ['Golgi body and ER' => 'These have no DNA of their own.', 'Lysosomes and vacuoles' => 'These are single-membrane sacs without DNA.', 'Ribosomes and centrioles' => 'Ribosomes have RNA, not their own DNA.'], 'Mitochondria and chloroplasts have their own circular DNA and 70S ribosomes (semi-autonomous).', 'Semi-autonomous organelles');
        $add(3, 'membrane', 'The fluid mosaic model was proposed by:', 'Singer and Nicolson', ['Watson and Crick' => 'They gave the DNA double helix.', 'Schleiden and Schwann' => 'They gave the cell theory.', 'Robertson' => 'Robertson gave the unit membrane idea.'], 'Singer and Nicolson proposed the fluid mosaic model in 1972.', 'Fluid mosaic model');
        $add(3, 'nucleus', 'A chromosome with the centromere near one end is:', 'Acrocentric', ['Metacentric' => 'Metacentric has the centromere in the middle.', 'Telocentric' => 'Telocentric has it at the very tip.', 'Submetacentric' => 'Submetacentric has it a little away from the middle.'], 'Acrocentric: centromere very close to one end, one arm very short.', 'Chromosome types by centromere');
        $add(3, 'organelle', 'Rough ER is rough because of:', 'Ribosomes on its surface', ['Lipid droplets' => 'Lipid making happens in the smooth ER.', 'Cellulose fibres' => 'Cellulose is in the cell wall.', 'Lysosomes attached' => 'Lysosomes are separate organelles.'], 'Ribosomes stuck to the outside make the ER look rough.', 'Rough vs smooth ER');
        $add(3, 'cell_types', 'Mesosomes are found in:', 'Prokaryotic cells', ['Plant cells' => 'Mesosomes are infoldings of the bacterial membrane.', 'Animal cells' => 'Animal cells have no mesosomes.', 'Fungal cells' => 'Fungi are eukaryotes without mesosomes.'], 'Mesosomes are infoldings of the plasma membrane in bacteria.', 'Mesosomes');
        $add(4, 'organelle', 'Glycosylation of proteins mainly happens in the:', 'Golgi apparatus', ['Mitochondria' => 'Mitochondria make ATP.', 'Nucleolus' => 'The nucleolus makes rRNA.', 'Ribosomes' => 'Ribosomes make the protein chain; sugars are added later.'], 'Glycoproteins and glycolipids are formed mainly in the Golgi.', 'Golgi functions');
        $add(4, 'membrane', 'The ratio of protein to lipid in the human red blood cell membrane is about:', '52% protein, 40% lipid', ['40% protein, 52% lipid' => 'The two numbers are swapped.', '90% protein, 10% lipid' => 'Far too much protein.', 'Equal parts' => 'NCERT gives 52 and 40, not equal.'], 'NCERT: the RBC membrane has about 52% protein and 40% lipid.', 'Membrane composition (NCERT figure)');
        $add(4, 'nucleus', 'The nuclear envelope is continuous with the:', 'Endoplasmic reticulum', ['Golgi apparatus' => 'The Golgi is close but not continuous with it.', 'Plasma membrane' => 'The plasma membrane is the cell\'s outer boundary.', 'Lysosome' => 'Lysosomes are separate sacs.'], 'The outer nuclear membrane continues into the ER.', 'Endomembrane system');
        $add(4, 'cell_types', 'Which is NOT part of the endomembrane system?', 'Mitochondria', ['Golgi apparatus' => 'The Golgi is part of it.', 'Lysosomes' => 'Lysosomes are part of it.', 'Endoplasmic reticulum' => 'The ER is part of it.'], 'Mitochondria, chloroplasts and peroxisomes work on their own and are not part of the endomembrane system.', 'Endomembrane system');
        $add(5, 'organelle', 'The cristae of mitochondria increase the:', 'Surface area for respiration enzymes', ['Volume of the matrix' => 'Cristae fold the inner membrane; they do not add matrix volume.', 'Number of ribosomes' => 'Ribosomes are in the matrix, not on the cristae.', 'Thickness of the outer membrane' => 'The outer membrane is smooth.'], 'Folding the inner membrane gives more area for the enzymes of the electron transport chain.', 'Mitochondrial structure');
        $add(5, 'nucleus', 'Satellite in a chromosome refers to:', 'A small piece beyond a secondary constriction', ['The centromere' => 'The centromere is the primary constriction.', 'The telomere' => 'Telomeres are the chromosome tips.', 'The kinetochore' => 'Kinetochores are discs at the centromere.'], 'Some chromosomes have a secondary constriction with a small knob, the satellite.', 'Chromosome structure');
        $add(5, 'membrane', 'Movement of ions against their concentration gradient across a membrane needs:', 'Energy (ATP) and carrier proteins', ['Only a concentration gradient' => 'A gradient drives passive movement, not uphill movement.', 'Only water channels' => 'Aquaporins carry water, not ions uphill.', 'No proteins at all' => 'Ions cannot cross the lipid layer without proteins.'], 'Active transport uses ATP-driven pumps, like the Na⁺/K⁺ pump.', 'Active transport');

        return [
            'subject' => 'Biology', 'unit_like' => '%Cell%', 'topic' => 'Cell organelles and membrane',
            'patterns' => [
                'organelle' => ['Organelle and its job', 'Match the organelle to what it does', 9],
                'cell_types' => ['Prokaryote vs eukaryote', 'What each cell type has', 6],
                'membrane' => ['Cell membrane and transport', 'Structure and movement across it', 5],
                'nucleus' => ['Nucleus and chromosomes', 'Parts of the nucleus and chromosome types', 4],
                'discovery' => ['Who discovered what', 'Scientists and the cell theory', 3],
            ],
            'questions' => $q,
            'pack' => [
                'notes' => ['markdown' => "## Cell theory\nCells are the basic unit of life, and **all cells come from cells** (Virchow).\n\n## Two kinds of cells\n- **Prokaryotes** (bacteria): no nuclear envelope, 70S ribosomes, mesosomes\n- **Eukaryotes**: a true nucleus, membrane-bound organelles, 80S ribosomes\n\n## Organelles at a glance\n- Mitochondria: ATP (own DNA)\n- Chloroplasts: photosynthesis (own DNA)\n- Golgi: packing and glycosylation\n- Lysosomes: digestion, the suicide bag"],
                'key_formulas' => ['items' => ['Prokaryotic ribosome: 70S = 50S + 30S', 'Eukaryotic ribosome: 80S = 60S + 40S']],
                'flashcards' => ['cards' => [['front' => 'Suicide bag', 'back' => 'Lysosome'], ['front' => 'Site of rRNA synthesis', 'back' => 'Nucleolus']]],
                'tips' => ['items' => ['Make a two-column table: prokaryote vs eukaryote. NEET loves "which is NOT…".']],
                'traps' => ['items' => [['trap' => '70S vs 80S', 'why_students_fall' => 'Mitochondria and chloroplasts have 70S ribosomes even in eukaryotes', 'how_to_avoid' => 'Remember: semi-autonomous organelles are like bacteria inside']]],
                'examiner_card' => ['what_gets_asked' => ['Organelle and its job', 'Which is NOT part of the endomembrane system'], 'common_traps' => ['70S ribosomes in mitochondria'], 'time_savers' => ['Eliminate options with the prokaryote/eukaryote table']],
            ],
        ];
    }

    /** Sprint 20C: a JEE Main Maths chapter with Bhaskara: L1–L7 choice questions and numerical answers. */
    private function maths(): array
    {
        $q = [];
        $add = function (int $level, string $code, string $stem, string $right, array $wrong, array $solution, string $concept) use (&$q) {
            $q[] = [$level, $code, $stem, $right, $wrong, $solution, $concept];
        };
        $add(1, 'roots', 'The roots of x² − 5x + 6 = 0 are:', '2 and 3', ['−2 and −3' => 'The roots make each factor zero: (x − 2)(x − 3), so the signs flip.', '1 and 6' => 'Their product is 6, but their sum is 7, not 5.', '2 and −3' => 'Their product would be −6, not +6.'], ['Factor: x² − 5x + 6 = (x − 2)(x − 3)', 'Each factor zero: x = 2 or x = 3'], 'Roots by factoring');
        $add(1, 'sum_product', 'For 2x² − 8x + 3 = 0, the sum of the roots is:', '4', ['−4' => 'Sum = −b/a = −(−8)/2 = +4: the minus sign was missed.', '8' => 'Divide by a = 2.', '3/2' => 'That is the product c/a.'], ['Sum of roots = −b/a', '= −(−8)/2 = 4'], 'Sum and product of roots');
        $add(2, 'discriminant', 'x² + 4x + k = 0 has equal roots when k is:', '4', ['−4' => 'D = 16 − 4k = 0 gives k = +4.', '16' => 'The 4 in 4ac was missed.', '2' => 'Half of b is 2; k is its square.'], ['Equal roots: D = b² − 4ac = 0', '16 − 4k = 0', 'k = 4'], 'Discriminant and equal roots');
        $add(2, 'nature', 'The roots of x² + x + 1 = 0 are:', 'Non-real (complex)', ['Real and equal' => 'D = 1 − 4 = −3, not 0.', 'Real and distinct' => 'D is negative, so the roots are not real.', 'Rational' => 'Rational roots need D to be a perfect square ≥ 0.'], ['D = 1² − 4·1·1 = −3', 'D < 0, so the roots are non-real'], 'Nature of roots');
        $add(3, 'sum_product', 'If α, β are roots of x² − 3x + 1 = 0, then α² + β² equals:', '7', ['9' => 'That is (α + β)²; subtract 2αβ.', '11' => '2αβ is subtracted, not added.', '5' => 'Subtract 2αβ = 2, not 4.'], ['α + β = 3, αβ = 1', 'α² + β² = (α + β)² − 2αβ', '= 9 − 2 = 7'], 'Symmetric functions of roots');
        $add(3, 'form_equation', 'The quadratic with roots 2 + √3 and 2 − √3 is:', 'x² − 4x + 1 = 0', ['x² + 4x + 1 = 0' => 'The x term is minus the sum: −4x.', 'x² − 4x − 1 = 0' => 'Product = 4 − 3 = +1.', 'x² − 4x + 7 = 0' => 'Product is (2)² − (√3)², not 4 + 3.'], ['Sum = 4, product = 4 − 3 = 1', 'x² − (sum)x + product = 0', 'x² − 4x + 1 = 0'], 'Forming an equation from roots');
        $add(4, 'range', 'For real x, x² − 6x + 13 is always at least:', '4', ['13' => 'That is its value at x = 0, not the least value.', '3' => 'x = 3 is where the least value happens.', '−4' => '(x − 3)² ≥ 0, so the expression is never below 4.'], ['Complete the square: (x − 3)² + 4', '(x − 3)² ≥ 0', 'Least value = 4'], 'Least value by completing the square');
        $add(4, 'discriminant', 'x² − 2mx + 9 = 0 has real roots when:', 'm ≤ −3 or m ≥ 3', ['−3 ≤ m ≤ 3' => 'The inequality m² ≥ 9 was flipped.', 'm ≥ 3 only' => 'm ≤ −3 also gives m² ≥ 9.', 'm ≥ 9' => 'm² ≥ 9, not m ≥ 9.'], ['Real roots: D ≥ 0', '4m² − 36 ≥ 0', 'm² ≥ 9, so m ≤ −3 or m ≥ 3'], 'Discriminant and real roots');
        $add(5, 'location', 'Both roots of x² − 2kx + k² − 1 = 0 lie strictly between −2 and 4. Then k lies in:', '(−1, 3)', ['(−2, 4)' => 'That is where the roots lie, not k.', '(−3, 5)' => 'Move the 1 the other way: k − 1 > −2 and k + 1 < 4.', '[−1, 3]' => 'At the ends a root would equal −2 or 4.'], ['(x − k)² = 1, so the roots are k − 1 and k + 1', 'k − 1 > −2 and k + 1 < 4', '−1 < k < 3'], 'Location of roots');
        $add(6, 'sum_product', 'If α, β are roots of x² − x + 1 = 0, then α²⁰²⁶ + β²⁰²⁶ equals:', '−1', ['1' => 'α⁶ = 1, and 2026 leaves 4: ω + ω² = −1.', '2' => 'That would need α⁴ = β⁴ = 1.', '0' => 'ω + ω² is −1, not 0.'], ['The roots are −ω and −ω², so α⁶ = β⁶ = 1', '2026 = 6 × 337 + 4', 'α⁴ + β⁴ = ω⁴ + ω⁸ = ω + ω²', '= −1'], 'Cube roots of unity in quadratics');
        $add(7, 'location', 'x² − 2ax + a² + a − 3 = 0 has real roots, both less than 3, exactly when:', 'a < 2', ['a ≤ 3' => 'That is only D ≥ 0; also need f(3) > 0.', 'a < 3' => 'That is only the vertex condition.', '2 < a ≤ 3' => 'f(3) = (a − 2)(a − 3) must be positive, not negative.'], ['D ≥ 0: 12 − 4a ≥ 0, so a ≤ 3', 'f(3) > 0: (a − 2)(a − 3) > 0, so a < 2 or a > 3', 'Vertex a < 3', 'All together: a < 2'], 'Location of roots: D, f(k) and vertex together');

        return [
            'subject' => 'Mathematics', 'unit_like' => '%quadratic%', 'topic' => 'Quadratic equations: roots and coefficients',
            'patterns' => [
                'roots' => ['Finding roots', 'Factor or use the formula', 5],
                'sum_product' => ['Sum and product of roots', '−b/a and c/a, and expressions in α, β', 9],
                'discriminant' => ['Discriminant conditions', 'Equal, real or non-real roots', 7],
                'nature' => ['Nature of roots', 'Read the sign of D', 4],
                'form_equation' => ['Equation from roots', 'x² − (sum)x + product = 0', 5],
                'range' => ['Least or greatest value', 'Complete the square', 4],
                'location' => ['Location of roots', 'D, f(k) and the vertex', 6],
            ],
            'questions' => $q,
            'numerical' => [
                [1, 'sum_product', 'If α, β are the roots of x² − 7x + 10 = 0, find αβ.', 10, ['Product of roots = c/a', '= 10/1 = 10'], 'Product of roots'],
                [2, 'discriminant', 'Find k (k > 0) for which 4x² − kx + 9 = 0 has equal roots.', 12, ['Equal roots: k² − 4·4·9 = 0', 'k² = 144', 'k = 12'], 'Discriminant and equal roots'],
                [3, 'sum_product', 'α, β are roots of x² − 4x + 2 = 0. Find α³ + β³.', 40, ['α + β = 4, αβ = 2', 'α³ + β³ = (α + β)³ − 3αβ(α + β)', '= 64 − 24 = 40'], 'Symmetric functions of roots'],
                [4, 'range', 'Find the least value of 2x² − 8x + 11 for real x.', 3, ['2x² − 8x + 11 = 2(x − 2)² + 3', 'Least value = 3 at x = 2'], 'Least value by completing the square'],
                [5, 'form_equation', 'α, β are roots of x² − 6x + 4 = 0. The equation with roots α², β² is x² − px + q = 0. Find p + q.', 44, ['α + β = 6, αβ = 4', 'p = α² + β² = 36 − 8 = 28', 'q = α²β² = 16', 'p + q = 44'], 'Forming an equation from roots'],
                [6, 'location', 'How many integers k make both roots of x² − 2kx + k² − 4 = 0 lie strictly between −5 and 5?', 5, ['Roots are k − 2 and k + 2', 'k − 2 > −5 and k + 2 < 5', '−3 < k < 3: k = −2, −1, 0, 1, 2', '5 integers'], 'Location of roots'],
            ],
            'pack' => [
                'notes' => ['markdown' => "## Roots and coefficients\nFor ax² + bx + c = 0: **sum = −b/a**, **product = c/a**.\n\n## The discriminant D = b² − 4ac\n- D > 0: real and distinct\n- D = 0: real and equal\n- D < 0: non-real (complex)\n\n## Location of roots (both less than k)\nAll three together: **D ≥ 0**, **a·f(k) > 0**, **vertex −b/2a < k**."],
                'key_formulas' => ['items' => ['α + β = −b/a, αβ = c/a', 'α² + β² = (α + β)² − 2αβ', 'α³ + β³ = (α + β)³ − 3αβ(α + β)', 'D = b² − 4ac']],
                'flashcards' => ['cards' => [['front' => 'Equal roots', 'back' => 'D = 0'], ['front' => 'Equation from roots', 'back' => 'x² − (sum)x + product = 0']]],
                'tips' => ['items' => ['JEE Main loves α, β expressions: always rewrite them in α + β and αβ first.']],
                'traps' => ['items' => [['trap' => 'Sign of the sum', 'why_students_fall' => 'Writing b/a instead of −b/a', 'how_to_avoid' => 'Say it aloud: sum is minus b by a']]],
                'examiner_card' => ['what_gets_asked' => ['Expressions in α and β', 'Location of roots with a parameter'], 'common_traps' => ['Only checking D for location questions'], 'time_savers' => ['Complete the square for least values']],
            ],
        ];
    }
}

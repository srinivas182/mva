/**
 * Lesson scene format (version 1).
 *
 * One scene file describes what is on screen for one scene of a lesson script: the objects,
 * and a timeline of events in seconds that follows the narration. The same file is rendered
 * to video and runs as an interactive 3D scene in the student app.
 *
 * Units: one scene unit ≈ 10 cm. +y is up, the camera looks towards −z from the front.
 */

export type Vec3 = [number, number, number];

export type CameraPreset = 'front' | 'side' | 'top' | 'three_quarter' | 'close_up' | 'orbit';

export type Optic = 'convex_lens' | 'concave_lens' | 'concave_mirror' | 'convex_mirror';

interface Base {
    id: string;
    /** Shown in the builder's object list. */
    name?: string;
}

/** An approved model from the 3D library. */
export interface ModelObject extends Base {
    kind: 'model';
    modelId: number;
    position: Vec3;
    /** Degrees around x, y, z. */
    rotation: Vec3;
    scale: number;
}

/** A label that points at an object or one of its named parts. */
export interface LabelObject extends Base {
    kind: 'label';
    text: string;
    position: Vec3;
    target?: { object: string; part?: string };
}

export interface ArrowObject extends Base {
    kind: 'arrow';
    from: Vec3;
    to: Vec3;
    color: string;
}

/** A short text or formula card, e.g. "1/v − 1/u = 1/f". */
export interface TextObject extends Base {
    kind: 'text';
    text: string;
    position: Vec3;
    size: number;
}

/**
 * A ray diagram drawn from the lens or mirror formula, so the rays are always correct for the
 * chosen focal length and object distance (in cm, given as positive magnitudes).
 */
export interface RaysObject extends Base {
    kind: 'rays';
    optic: Optic;
    focalLength: number;
    objectDistance: number;
    objectHeight: number;
    position: Vec3;
    /** Sprint 18D: problem scenes hide the image and stop the rays at the optic, so the scene never gives the answer away. */
    hideImage?: boolean;
}

/** Sprint 18A: a board where the working appears step by step, in time with the voice. */
export interface BoardObject extends Base {
    kind: 'board';
    position: Vec3;
    /** Width in scene units (height follows the steps). */
    width: number;
    title?: string;
    /** Each step appears at its time t. math: TeX-like (x^2, v_0, \frac{a}{b}, \lambda). */
    steps: { t: number; text: string; math?: boolean; highlight?: boolean }[];
}

/** Sprint 18A: a slide: a title and bullets that appear one by one. */
export interface SlideObject extends Base {
    kind: 'slide';
    position: Vec3;
    width: number;
    title: string;
    bullets: { t: number; text: string }[];
}

/** Sprint 18A: one typeset formula, e.g. \frac{1}{v} - \frac{1}{u} = \frac{1}{f}. */
export interface EquationObject extends Base {
    kind: 'equation';
    position: Vec3;
    tex: string;
    size: number;
}

/** Sprint 18A: a graph of y = f(x) that can change with one parameter (a "set" event moves it). */
export interface GraphObject extends Base {
    kind: 'graph';
    position: Vec3;
    width: number;
    height: number;
    x: [number, number];
    y: [number, number];
    /** In x and the parameter, e.g. "k*x^2" or "sin(x)". */
    expr: string;
    param?: { name: string; value: number; label?: string };
    xLabel?: string;
    yLabel?: string;
    points?: { x: number; y: number; label?: string }[];
}

/**
 * Sprint 21E: an exact, labelled specimen built by MVA in the engine (cells, plant sections,
 * apparatus), where AI models get one exam detail wrong. Part names can be labelled and
 * highlighted; "value" is the specimen's one moving quantity, changed with a "set" event:
 * stomata how open (0–1), meter bridge balance length (cm), optical bench object distance (cm).
 */
export type SpecimenPreset =
    | 'blood_cells'
    | 'mitochondrion'
    | 'stomata'
    | 'root_dicot'
    | 'root_monocot'
    | 'stem_dicot'
    | 'stem_monocot'
    | 'meter_bridge'
    | 'optical_bench'
    // Sprint 22F: set 2
    | 'eye'
    | 'ear'
    | 'chromosome'
    | 'sperm'
    | 'ovum'
    | 'blastocyst'
    | 'bacterium'
    | 'bacteriophage'
    | 'hiv'
    // Sprint 23G: set 3
    | 'endocrine'
    | 'ovary_section'
    | 'anther'
    | 'ovule'
    | 'flower_ls'
    | 'maize_grain'
    | 'male_reproductive'
    | 'xylem_phloem'
    // Sprint 24G: set 4
    | 'neuron'
    | 'nephron'
    | 'heart_section'
    | 'alveoli'
    | 'sarcomere'
    | 'dna_replication'
    | 'transcription_translation'
    | 'cell_division'
    | 'leaf_section'
    | 'double_fertilisation';

export interface SpecimenObject extends Base {
    kind: 'specimen';
    preset: SpecimenPreset;
    position: Vec3;
    rotation: Vec3;
    scale: number;
    value?: number;
    /** optical bench: focal length of the lens in cm. */
    focalLength?: number;
}

export type SceneObject = ModelObject | LabelObject | ArrowObject | TextObject | RaysObject | BoardObject | SlideObject | EquationObject | GraphObject | SpecimenObject;

export type EventAction = 'show' | 'hide' | 'move' | 'rotate' | 'highlight' | 'explode' | 'camera' | 'set';

export interface SceneEvent {
    /** Seconds from the start of the scene. */
    t: number;
    action: EventAction;
    /** Object id; not used for camera events. */
    target?: string;
    /** move: new position; rotate: new rotation in degrees. */
    to?: Vec3;
    /** highlight: the named part (omit for the whole object). */
    part?: string;
    /** highlight: colour, or null to clear. */
    color?: string | null;
    /** explode: 0 (closed) to 1 (fully apart). */
    amount?: number;
    /** set (graph or specimen): the parameter's new value. */
    value?: number;
    /** camera: preset to move to. */
    preset?: CameraPreset;
    /** Seconds the change takes; default 1. */
    duration?: number;
}

export interface SceneDoc {
    version: 1;
    /** Seconds; follows the narration. */
    duration: number;
    background: string;
    camera: CameraPreset;
    objects: SceneObject[];
    events: SceneEvent[];
}

export const CAMERA_PRESETS: Record<CameraPreset, { position: Vec3; target: Vec3 }> = {
    front: { position: [0, 1.2, 8], target: [0, 0.6, 0] },
    side: { position: [8, 1.2, 0], target: [0, 0.6, 0] },
    top: { position: [0, 9, 0.01], target: [0, 0, 0] },
    three_quarter: { position: [5.5, 3.5, 5.5], target: [0, 0.6, 0] },
    close_up: { position: [0, 0.9, 3.5], target: [0, 0.6, 0] },
    orbit: { position: [6, 2.5, 6], target: [0, 0.6, 0] },
};

export function emptyScene(duration = 20): SceneDoc {
    return { version: 1, duration, background: '#0B2F3A', camera: 'front', objects: [], events: [] };
}

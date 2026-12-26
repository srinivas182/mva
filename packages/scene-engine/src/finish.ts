/**
 * Sprint 21D: the MVA visual standard, as pure rules (tested without WebGL):
 * - every model's materials get a role from its part names: glass, metal, liquid, tissue or matte;
 * - each role has one physical look (roughness, metalness, transmission, clearcoat), so free,
 *   bought and AI-made models look like one studio made them;
 * - the focus glow breathes gently instead of switching on and off.
 */
export type MaterialRole = 'glass' | 'metal' | 'liquid' | 'tissue' | 'matte';

const RULES: [MaterialRole, RegExp][] = [
    ['glass', /glass|beaker|flask|burette|buret|pipette|test.?tube|lens|prism|cuvette|condenser|funnel|bulb|cornea/i],
    ['liquid', /liquid|water|solution|fluid|blood|plasma|vitreous|aqueous/i],
    ['metal', /metal|steel|iron|copper|brass|alumin|silver|gold|wire|coil|screw|clamp|stand|rod|gauge|magnet|electrode|terminal/i],
    ['tissue', /heart|ventricle|atri|aorta|vein|artery|muscle|lung|alveol|kidney|nephron|brain|cortex|liver|stomach|intestine|colon|membrane|cell|organ|tissue|skin|nerve|neuron|synapse|leaf|petal|root|stem/i],
];

export function materialRole(name: string): MaterialRole {
    for (const [role, re] of RULES) if (re.test(name)) return role;
    return 'matte';
}

export interface Look {
    roughness: number;
    metalness: number;
    transmission?: number;
    ior?: number;
    thickness?: number;
    clearcoat?: number;
    clearcoatRoughness?: number;
    sheen?: number;
}

export const LOOKS: Record<MaterialRole, Look> = {
    glass: { roughness: 0.04, metalness: 0, transmission: 0.92, ior: 1.5, thickness: 0.15, clearcoat: 1, clearcoatRoughness: 0.05 },
    liquid: { roughness: 0.08, metalness: 0, transmission: 0.6, ior: 1.33, thickness: 0.3 },
    metal: { roughness: 0.32, metalness: 1, clearcoat: 0.2, clearcoatRoughness: 0.3 },
    tissue: { roughness: 0.42, metalness: 0, clearcoat: 0.35, clearcoatRoughness: 0.35, sheen: 0.4 },
    matte: { roughness: 0.6, metalness: 0, clearcoat: 0.1, clearcoatRoughness: 0.5 },
};

/** The focus glow at time t (seconds): breathes between 0.35 and 0.75, one breath every 1.6 s. */
export function glow(t: number): number {
    return 0.55 + 0.2 * Math.sin((t * 2 * Math.PI) / 1.6);
}

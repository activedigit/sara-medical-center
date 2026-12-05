/**
 * Blood vessels and nerves of the hologram body: trees of tubes (tube.ts) in world coordinates.
 *
 * The two vessel meshes are coloured by the blood they carry, not by vessel type: the "arteries" mesh
 * holds oxygen-rich blood (the arteries of the body and the pulmonary veins, which bring blood back
 * from the lungs), the "veins" mesh oxygen-poor blood (the veins of the body and the pulmonary
 * arteries, which take it to the lungs). aFlow runs the way the blood moves; in the nerves it runs from
 * the spinal cord outwards.
 *
 * Paths are written for the person's left side (+x) and placed on either side with onSide().
 * Coordinates as in sdf.ts: metres, y up, feet on y = 0, facing +z.
 */
import type { BufferGeometry } from 'three';
import { insideLung, LOBES, ribPath, spineZ, vertebraRadius } from './anatomy';
import { growBranches, merge, onSide, random, tree, type Branch, type V3 } from './tube';

/** Lengths of the four fingers, little finger first (as the finger bones in anatomy.ts). */
const fingerLength = (j: number) => 0.088 - Math.abs(j - 1.4) * 0.012;
const fingerZ = (j: number) => -0.006 + j * 0.0095;

/**
 * Lobar branches of a pulmonary vessel: they follow the bronchi of each lobe on `side` and fork
 * twice inside the lung. `start` gives the first point of the branch for each lobe.
 */
function lobar(side: 1 | -1, start: (lobe: number) => V3, radius: number, seed: number): Branch[] {
  const rand = random(seed);
  const out: Branch[] = [];
  LOBES.forEach((lobe, i) => {
    if (lobe.side !== side) return;
    const b = growBranches(start(i), lobe.dir, lobe.length * 1.1, radius, { inside: (q) => insideLung(q), depth: 2, spread: 0.5, rand });
    if (b) out.push(b);
  });
  return out;
}

/* ------------------------------------------------------------------ arteries (oxygen-rich) */

function headArteries(s: number): Branch[] {
  return [
    {
      // internal carotid, through the skull base into the middle cerebral artery on the side of the brain
      pts: onSide(s, [[0.029, 1.562, 0.014], [0.03, 1.59, 0], [0.024, 1.612, -0.008], [0.02, 1.625, -0.004], [0.04, 1.638, 0.004], [0.053, 1.655, -0.006], [0.054, 1.68, -0.028], [0.045, 1.698, -0.044]]),
      r: [0.0034, 0.0017],
      kids: [
        // anterior cerebral artery, over the top of the brain between the hemispheres
        { pts: onSide(s, [[0.02, 1.625, -0.004], [0.006, 1.64, 0.03], [0.005, 1.69, 0.042], [0.005, 1.722, 0], [0.005, 1.71, -0.05]]), r: 0.0016 },
      ],
    },
    {
      // external carotid: the face and the scalp
      pts: onSide(s, [[0.029, 1.562, 0.014], [0.034, 1.58, 0.02]]),
      r: 0.003,
      kids: [
        { pts: onSide(s, [[0.034, 1.58, 0.02], [0.042, 1.576, 0.032], [0.041, 1.566, 0.046], [0.033, 1.588, 0.066], [0.02, 1.612, 0.074]]), r: [0.0022, 0.0014] }, // facial
        { pts: onSide(s, [[0.034, 1.58, 0.02], [0.053, 1.596, 0.008], [0.062, 1.618, 0.012], [0.066, 1.66, 0.016], [0.05, 1.7, 0.034]]), r: [0.0022, 0.0013] }, // superficial temporal
      ],
    },
  ];
}

function armArteries(s: number): Branch {
  const fingers: Branch[] = [0, 1, 2, 3].map((j) => {
    const z = fingerZ(j);
    return { pts: onSide(s, [[0.308, 0.848, z], [0.311, 0.83, z * 1.05], [0.313, 0.878 - fingerLength(j), z * 1.1]]), r: 0.0012 };
  });
  return {
    // axillary and brachial artery, down the inner side of the upper arm to the front of the elbow
    pts: onSide(s, [[0.075, 1.45, 0.006], [0.11, 1.438, 0], [0.145, 1.425, -0.002], [0.17, 1.4, 0.004], [0.183, 1.365, 0.008], [0.203, 1.28, 0.004], [0.226, 1.19, -0.002], [0.244, 1.14, 0.006]]),
    r: [0.0042, 0.0032],
    kids: [
      { pts: onSide(s, [[0.18, 1.36, 0.004], [0.195, 1.3, -0.02], [0.215, 1.22, -0.03], [0.24, 1.16, -0.03]]), r: [0.0018, 0.0013] }, // deep brachial
      {
        // radial artery (the wrist pulse), ending in the palmar arch
        pts: onSide(s, [[0.244, 1.14, 0.006], [0.258, 1.08, 0.012], [0.278, 0.98, 0.02], [0.296, 0.905, 0.024], [0.304, 0.872, 0.024], [0.308, 0.852, 0.022], [0.309, 0.846, 0.008], [0.309, 0.85, -0.003]]),
        r: [0.0026, 0.0017],
        kids: [{ pts: onSide(s, [[0.302, 0.885, 0.024], [0.307, 0.86, 0.036], [0.311, 0.84, 0.046], [0.313, 0.824, 0.052]]), r: 0.0013 }, ...fingers],
      },
      { pts: onSide(s, [[0.244, 1.14, 0.006], [0.252, 1.09, -0.004], [0.27, 0.99, -0.012], [0.29, 0.905, -0.008], [0.303, 0.874, -0.003], [0.309, 0.85, -0.003]]), r: [0.0026, 0.0018] }, // ulnar
    ],
  };
}

function legArteries(s: number): Branch {
  return {
    // common iliac artery
    pts: onSide(s, [[0.004, 1.02, -0.002], [0.025, 0.99, 0], [0.045, 0.965, 0.006]]),
    r: [0.006, 0.0052],
    kids: [
      {
        // internal iliac: pelvis and buttock
        pts: onSide(s, [[0.045, 0.965, 0.006], [0.05, 0.94, -0.018], [0.045, 0.915, -0.03]]),
        r: [0.0035, 0.0025],
        kids: [{ pts: onSide(s, [[0.05, 0.938, -0.02], [0.065, 0.93, -0.045], [0.08, 0.915, -0.06]]), r: 0.002 }],
      },
      {
        // external iliac, femoral artery down the front of the thigh, popliteal artery behind the knee
        pts: onSide(s, [[0.045, 0.965, 0.006], [0.06, 0.935, 0.025], [0.072, 0.905, 0.04], [0.078, 0.86, 0.045], [0.08, 0.78, 0.04], [0.084, 0.7, 0.03], [0.09, 0.62, 0.012], [0.097, 0.57, -0.015], [0.1, 0.52, -0.025], [0.1, 0.48, -0.024]]),
        r: [0.0048, 0.0036],
        kids: [
          { pts: onSide(s, [[0.078, 0.86, 0.045], [0.088, 0.82, 0.03], [0.1, 0.72, 0.01], [0.105, 0.64, -0.005]]), r: [0.0032, 0.002] }, // deep femoral
          {
            // anterior tibial, on to the top of the foot
            pts: onSide(s, [[0.1, 0.48, -0.024], [0.112, 0.46, -0.004], [0.118, 0.4, 0.004], [0.118, 0.25, 0.004], [0.115, 0.12, 0.004], [0.112, 0.082, 0.004], [0.113, 0.066, 0.03], [0.115, 0.056, 0.06], [0.118, 0.045, 0.1]]),
            r: [0.0028, 0.0016],
          },
          {
            // posterior tibial, behind the inner ankle into the sole
            pts: onSide(s, [[0.1, 0.48, -0.024], [0.098, 0.4, -0.03], [0.096, 0.25, -0.03], [0.093, 0.12, -0.022], [0.092, 0.075, -0.012], [0.097, 0.03, 0.02], [0.105, 0.022, 0.07], [0.112, 0.02, 0.11]]),
            r: [0.0028, 0.0016],
            kids: [{ pts: onSide(s, [[0.099, 0.44, -0.028], [0.112, 0.35, -0.03], [0.118, 0.22, -0.026], [0.118, 0.13, -0.02]]), r: [0.002, 0.0014] }], // peroneal
          },
        ],
      },
    ],
  };
}

function aorta(): Branch {
  return {
    // ascending aorta, the arch over the left bronchus, then down in front of the spine
    pts: [[-0.008, 1.336, 0.014], [-0.012, 1.362, 0.022], [-0.012, 1.388, 0.02], [-0.003, 1.404, 0.014], [0.012, 1.404, 0], [0.02, 1.39, -0.018], [0.02, 1.36, -0.028], [0.016, 1.3, -0.027], [0.013, 1.24, -0.023], [0.01, 1.18, -0.015], [0.008, 1.12, -0.006], [0.006, 1.06, -0.003], [0.004, 1.02, -0.002]],
    r: [0.011, 0.0068],
    kids: [
      {
        // brachiocephalic trunk: right carotid and right subclavian
        pts: [[-0.006, 1.402, 0.016], [-0.016, 1.425, 0.016], [-0.022, 1.44, 0.016]],
        r: [0.0055, 0.005],
        kids: [
          { pts: onSide(-1, [[0.022, 1.44, 0.016], [0.026, 1.48, 0.018], [0.028, 1.53, 0.016], [0.029, 1.562, 0.014]]), r: 0.0042, kids: headArteries(-1) },
          { pts: onSide(-1, [[0.022, 1.44, 0.016], [0.045, 1.452, 0.012], [0.075, 1.45, 0.006]]), r: 0.0045, kids: [armArteries(-1)] },
        ],
      },
      { pts: [[0.004, 1.405, 0.01], [0.012, 1.43, 0.014], [0.024, 1.47, 0.017], [0.028, 1.53, 0.016], [0.029, 1.562, 0.014]], r: 0.0042, kids: headArteries(1) }, // left carotid
      { pts: [[0.014, 1.401, -0.006], [0.022, 1.43, -0.002], [0.045, 1.448, 0.004], [0.075, 1.45, 0.006]], r: 0.0045, kids: [armArteries(1)] }, // left subclavian
      {
        // celiac trunk: liver, spleen, stomach
        pts: [[0.009, 1.175, -0.012], [0.008, 1.168, 0.004]],
        r: 0.0038,
        kids: [
          { pts: [[0.008, 1.168, 0.004], [-0.02, 1.165, 0.012], [-0.045, 1.158, 0.018]], r: [0.0026, 0.002] },
          { pts: [[0.008, 1.168, 0.004], [0.035, 1.162, -0.004], [0.06, 1.16, -0.015], [0.08, 1.165, -0.024]], r: [0.0026, 0.002] },
          { pts: [[0.008, 1.168, 0.004], [0.022, 1.18, 0.014], [0.035, 1.178, 0.022]], r: 0.0016 },
        ],
      },
      {
        // superior mesenteric artery, fanning out to the small intestine and the right colon
        pts: [[0.007, 1.152, -0.008], [0.006, 1.135, 0.012], [0, 1.09, 0.026], [-0.018, 1.03, 0.03], [-0.045, 0.99, 0.03]],
        r: [0.0042, 0.0022],
        kids: [
          { pts: [[0.004, 1.12, 0.018], [0.035, 1.075, 0.035], [0.055, 1.045, 0.04]], r: 0.0018 },
          { pts: [[0.002, 1.1, 0.022], [0.04, 1.03, 0.04], [0.05, 0.995, 0.042]], r: 0.0018 },
          { pts: [[-0.004, 1.07, 0.028], [0.02, 1.0, 0.045], [0.025, 0.975, 0.045]], r: 0.0018 },
          { pts: [[-0.03, 1.01, 0.03], [-0.07, 0.985, 0.03]], r: 0.0018 },
          { pts: [[0, 1.095, 0.025], [-0.04, 1.07, 0.03], [-0.08, 1.06, 0.022]], r: 0.0018 },
          { pts: [[0.003, 1.12, 0.018], [-0.01, 1.095, 0.05], [-0.02, 1.085, 0.06]], r: 0.0018 },
        ],
      },
      { pts: [[0.008, 1.112, -0.006], [0.025, 1.108, -0.02], [0.042, 1.1, -0.032]], r: 0.003 }, // left renal
      { pts: [[0.006, 1.115, -0.006], [-0.02, 1.112, -0.022], [-0.042, 1.104, -0.032]], r: 0.003 }, // right renal
      { pts: [[0.005, 1.05, -0.002], [0.025, 1.035, 0.008], [0.05, 1.0, 0.015], [0.075, 0.975, 0.015]], r: [0.0022, 0.0015] }, // inferior mesenteric
      legArteries(1),
      legArteries(-1),
    ],
  };
}

/**
 * The four pulmonary veins, bringing oxygen-rich blood from the lungs into the left atrium.
 * Built with the flow towards the heart.
 */
function pulmonaryVeins(): Branch[] {
  const rand = random(23);
  const vein = (pts: V3[], dir: V3): Branch => {
    const end = pts[pts.length - 1];
    const kid = growBranches(end, dir, 0.042, 0.0036, { inside: (q) => insideLung(q), depth: 2, spread: 0.5, rand });
    return { pts, r: 0.0046, kids: kid ? [kid] : undefined };
  };
  return [
    vein([[0.022, 1.332, -0.014], [0.04, 1.34, -0.014], [0.052, 1.345, -0.012]], [0.5, 0.7, 0.35]),
    vein([[0.022, 1.316, -0.016], [0.045, 1.305, -0.02]], [0.45, -0.8, -0.3]),
    vein([[-0.02, 1.332, -0.014], [-0.042, 1.342, -0.012]], [-0.6, 0.6, 0.4]),
    vein([[-0.02, 1.316, -0.016], [-0.044, 1.304, -0.02]], [-0.4, -0.85, -0.3]),
  ];
}

/** Arteries of the body and the pulmonary veins (oxygen-rich blood), with aFlow. */
export function buildArteries(): BufferGeometry {
  return merge([tree([aorta()], 1), tree(pulmonaryVeins(), -1)]);
}

/* ------------------------------------------------------------------ veins (oxygen-poor) */

function neckArmVeins(s: number): Branch[] {
  return [
    {
      // internal jugular vein, from the sinuses of the skull down the side of the neck
      pts: onSide(s, [[0.032, 1.43, 0.024], [0.034, 1.47, 0.02], [0.035, 1.52, 0.014], [0.035, 1.56, 0.004], [0.034, 1.59, -0.012], [0.04, 1.603, -0.024], [0.048, 1.615, -0.035], [0.045, 1.632, -0.05], [0.03, 1.64, -0.068], [0, 1.642, -0.074]]),
      r: [0.0055, 0.003],
      // superior sagittal sinus along the top of the brain (drawn once, from the left)
      kids: s > 0 ? [{ pts: [[0, 1.642, -0.074], [0, 1.675, -0.076], [0, 1.71, -0.056], [0, 1.725, -0.02], [0, 1.717, 0.03], [0, 1.686, 0.056]], r: [0.003, 0.0018] }] : undefined,
    },
    {
      // subclavian and axillary vein
      pts: onSide(s, [[0.032, 1.43, 0.024], [0.06, 1.44, 0.02], [0.1, 1.432, 0.015], [0.14, 1.418, 0.01], [0.168, 1.395, 0.012]]),
      r: [0.0055, 0.0045],
      kids: [
        { pts: onSide(s, [[0.06, 1.44, 0.02], [0.045, 1.48, 0.014], [0.043, 1.53, 0.008], [0.044, 1.57, 0], [0.05, 1.596, 0]]), r: [0.0028, 0.002] }, // external jugular
        {
          // cephalic vein, up the outer side of the arm
          pts: onSide(s, [[0.14, 1.418, 0.01], [0.158, 1.41, 0.036], [0.18, 1.37, 0.036], [0.232, 1.3, 0.018], [0.258, 1.2, 0.008], [0.27, 1.13, 0.008], [0.285, 1.05, 0.014], [0.297, 0.97, 0.022], [0.304, 0.91, 0.026], [0.308, 0.878, 0.026]]),
          r: [0.003, 0.0022],
          kids: [{ pts: onSide(s, [[0.268, 1.128, 0.012], [0.252, 1.138, 0.018], [0.236, 1.15, 0.004], [0.228, 1.158, -0.018]]), r: 0.0022 }], // median cubital (where blood is drawn)
        },
        {
          // basilic vein, up the inner side of the arm
          pts: onSide(s, [[0.168, 1.395, 0.012], [0.19, 1.33, 0], [0.205, 1.24, -0.02], [0.222, 1.16, -0.026], [0.238, 1.12, -0.034], [0.262, 1.02, -0.028], [0.285, 0.92, -0.014], [0.3, 0.885, -0.008]]),
          r: [0.0034, 0.0022],
        },
      ],
    },
  ];
}

function legVeins(s: number): Branch[] {
  return [
    {
      // femoral and popliteal vein, beside the artery
      pts: onSide(s, [[0.04, 0.962, 0], [0.054, 0.935, 0.02], [0.064, 0.905, 0.038], [0.068, 0.87, 0.042], [0.074, 0.76, 0.032], [0.082, 0.66, 0.016], [0.092, 0.58, -0.012], [0.097, 0.53, -0.03]]),
      r: [0.0055, 0.004],
      kids: [
        {
          // great saphenous vein, the long vein up the inner side of the leg
          pts: onSide(s, [[0.068, 0.87, 0.042], [0.05, 0.84, 0.042], [0.042, 0.78, 0.03], [0.045, 0.7, 0.018], [0.055, 0.6, 0], [0.062, 0.53, -0.012], [0.07, 0.45, -0.01], [0.075, 0.35, -0.002], [0.082, 0.25, 0.002], [0.09, 0.15, 0.006], [0.096, 0.1, 0], [0.1, 0.074, 0.002], [0.103, 0.058, 0.03], [0.108, 0.054, 0.06], [0.12, 0.052, 0.072]]),
          r: [0.0032, 0.0022],
        },
        {
          // small saphenous vein, up the back of the calf
          pts: onSide(s, [[0.097, 0.53, -0.03], [0.1, 0.4, -0.06], [0.105, 0.3, -0.05], [0.108, 0.24, -0.04], [0.112, 0.18, -0.036], [0.12, 0.1, -0.03], [0.128, 0.06, 0]]),
          r: [0.0026, 0.0018],
        },
      ],
    },
  ];
}

function venaCavae(): Branch[] {
  return [
    {
      // superior vena cava, into the top of the right atrium
      pts: [[-0.034, 1.344, 0.024], [-0.032, 1.375, 0.024], [-0.03, 1.405, 0.022]],
      r: 0.0085,
      kids: [
        { pts: [[-0.03, 1.405, 0.022], [-0.032, 1.43, 0.024]], r: 0.007, kids: neckArmVeins(-1) }, // right brachiocephalic
        { pts: [[-0.03, 1.405, 0.022], [-0.008, 1.414, 0.032], [0.015, 1.422, 0.03], [0.032, 1.43, 0.024]], r: 0.0065, kids: neckArmVeins(1) }, // left brachiocephalic
      ],
    },
    {
      // inferior vena cava, up beside the aorta and through the liver into the right atrium
      pts: [[-0.032, 1.298, 0.018], [-0.028, 1.25, 0.002], [-0.022, 1.2, -0.006], [-0.02, 1.15, -0.008], [-0.018, 1.1, -0.006], [-0.014, 1.05, -0.002], [-0.008, 1.015, 0]],
      r: [0.0095, 0.0085],
      kids: [
        { pts: [[-0.022, 1.19, -0.005], [-0.045, 1.178, 0.008], [-0.072, 1.165, 0.018]], r: [0.004, 0.0025] }, // hepatic veins
        { pts: [[-0.021, 1.188, -0.004], [-0.028, 1.175, 0.025], [-0.022, 1.16, 0.045]], r: [0.0035, 0.002] },
        { pts: [[-0.02, 1.19, -0.004], [0, 1.18, 0.01], [0.02, 1.17, 0.02]], r: [0.003, 0.002] },
        { pts: [[-0.016, 1.1, -0.006], [-0.03, 1.099, -0.02], [-0.042, 1.097, -0.03]], r: 0.0034 }, // right renal
        { pts: [[-0.016, 1.103, -0.005], [0, 1.106, 0.008], [0.022, 1.102, -0.012], [0.042, 1.095, -0.03]], r: 0.0034 }, // left renal
        { pts: [[-0.008, 1.015, 0], [0.012, 0.99, -0.004], [0.04, 0.962, 0]], r: [0.0075, 0.0062], kids: legVeins(1) }, // left common iliac
        { pts: [[-0.008, 1.015, 0], [-0.025, 0.99, -0.004], [-0.04, 0.962, 0]], r: [0.0075, 0.0062], kids: legVeins(-1) }, // right common iliac
      ],
    },
  ];
}

/** The pulmonary trunk and arteries, taking oxygen-poor blood from the right ventricle to the lungs. */
function pulmonaryArteries(): Branch {
  return {
    pts: [[0.006, 1.335, 0.04], [0.014, 1.36, 0.036], [0.02, 1.376, 0.022]],
    r: 0.0095,
    kids: [
      {
        pts: [[0.02, 1.376, 0.022], [0, 1.374, 0.01], [-0.025, 1.37, 0], [-0.046, 1.365, -0.004]],
        r: 0.0072,
        kids: lobar(-1, (i) => (i === 0 ? [-0.03, 1.369, -0.001] : [-0.046, 1.365, -0.004]), 0.0042, 11),
      },
      {
        pts: [[0.02, 1.376, 0.022], [0.036, 1.38, 0.008], [0.052, 1.372, -0.004]],
        r: 0.007,
        kids: lobar(1, () => [0.052, 1.372, -0.004], 0.0042, 13),
      },
    ],
  };
}

/** Veins of the body and the pulmonary arteries (oxygen-poor blood), with aFlow. */
export function buildVeins(): BufferGeometry {
  return merge([tree(venaCavae(), -1), tree([pulmonaryArteries()], 1)]);
}

/* ------------------------------------------------------------------ nerves */

function armNerves(s: number): Branch {
  // The median nerve supplies the thumb side of the hand, the ulnar nerve the little finger.
  const digital: Branch[] = [3, 2, 1].map((j) => ({
    pts: onSide(s, [[0.307, 0.862, 0.012], [0.31, 0.842, fingerZ(j)], [0.313, 0.88 - fingerLength(j), fingerZ(j) * 1.1]]),
    r: 0.001,
  }));
  return {
    // brachial plexus, from the lower neck under the collarbone into the armpit
    pts: onSide(s, [[0.004, 1.49, -0.029], [0.025, 1.475, -0.024], [0.05, 1.455, -0.012], [0.09, 1.44, -0.006], [0.13, 1.425, -0.006], [0.165, 1.392, -0.004]]),
    r: [0.0028, 0.0026],
    kids: [
      {
        // median nerve, through the middle of the arm and the wrist
        pts: onSide(s, [[0.165, 1.392, -0.004], [0.176, 1.37, 0.002], [0.198, 1.29, 0.002], [0.22, 1.2, -0.004], [0.238, 1.145, -0.002], [0.262, 1.06, 0.006], [0.282, 0.97, 0.008], [0.298, 0.905, 0.012], [0.307, 0.862, 0.012]]),
        r: [0.0024, 0.0016],
        kids: digital,
      },
      {
        // ulnar nerve, behind the inner side of the elbow (the "funny bone")
        pts: onSide(s, [[0.165, 1.392, -0.006], [0.172, 1.37, -0.01], [0.198, 1.28, -0.018], [0.226, 1.17, -0.03], [0.236, 1.13, -0.038], [0.255, 1.06, -0.026], [0.276, 0.97, -0.018], [0.289, 0.905, -0.012], [0.303, 0.872, -0.004], [0.309, 0.846, -0.004], [0.312, 0.808, -0.006]]),
        r: [0.0022, 0.0012],
      },
      {
        // radial nerve, round the back of the upper arm and down the thumb side of the forearm
        pts: onSide(s, [[0.165, 1.392, -0.008], [0.172, 1.37, -0.022], [0.19, 1.33, -0.035], [0.218, 1.25, -0.038], [0.262, 1.19, -0.018], [0.268, 1.14, -0.004], [0.285, 1.04, 0], [0.299, 0.95, 0.016], [0.304, 0.905, 0.024], [0.308, 0.876, 0.028]]),
        r: [0.0024, 0.0014],
      },
    ],
  };
}

function legNerves(s: number): Branch[] {
  return [
    {
      // femoral nerve, to the front of the thigh
      pts: onSide(s, [[0, 1.075, -0.052], [0.02, 1.06, -0.035], [0.04, 1.0, -0.008], [0.062, 0.945, 0.028], [0.082, 0.905, 0.042]]),
      r: [0.0026, 0.0024],
      kids: [
        { pts: onSide(s, [[0.082, 0.905, 0.042], [0.098, 0.84, 0.054], [0.106, 0.74, 0.05], [0.104, 0.62, 0.046]]), r: [0.0016, 0.001] },
        { pts: onSide(s, [[0.082, 0.905, 0.042], [0.116, 0.86, 0.034], [0.13, 0.76, 0.02]]), r: [0.0015, 0.001] },
        {
          // saphenous nerve, beside the great saphenous vein down to the foot
          pts: onSide(s, [[0.082, 0.905, 0.042], [0.076, 0.82, 0.042], [0.068, 0.7, 0.026], [0.062, 0.6, 0.006], [0.066, 0.52, -0.006], [0.076, 0.4, -0.004], [0.086, 0.25, 0.006], [0.094, 0.12, 0.01]]),
          r: [0.0013, 0.001],
        },
      ],
    },
    {
      // sciatic nerve, the body's thickest, down the back of the thigh
      pts: onSide(s, [[0, 0.985, -0.058], [0.03, 0.962, -0.062], [0.06, 0.93, -0.058], [0.08, 0.87, -0.046], [0.092, 0.75, -0.04], [0.097, 0.62, -0.035], [0.099, 0.58, -0.032]]),
      r: [0.0042, 0.0036],
      kids: [
        {
          // tibial nerve, down the calf and behind the inner ankle into the sole
          pts: onSide(s, [[0.099, 0.58, -0.032], [0.1, 0.52, -0.036], [0.1, 0.42, -0.04], [0.098, 0.25, -0.036], [0.094, 0.12, -0.026], [0.092, 0.08, -0.016], [0.098, 0.032, 0.024], [0.108, 0.026, 0.09]]),
          r: [0.003, 0.0016],
        },
        {
          // common peroneal nerve, round the outer side of the knee to the top of the foot
          pts: onSide(s, [[0.099, 0.58, -0.032], [0.12, 0.52, -0.03], [0.134, 0.47, -0.012], [0.128, 0.42, 0.012], [0.12, 0.3, 0.01], [0.116, 0.15, 0.006], [0.114, 0.1, 0.004], [0.113, 0.076, 0.004], [0.115, 0.06, 0.04], [0.118, 0.052, 0.09]]),
          r: [0.0024, 0.0013],
        },
      ],
    },
  ];
}

/** Intercostal nerves: from the spinal cord along the lower edge of ribs 3 to 10. */
function intercostalNerves(): Branch[] {
  const out: Branch[] = [];
  for (let i = 2; i <= 9; i++) {
    const yb = 1.448 - i * 0.0215;
    const canalZ = spineZ(yb) - vertebraRadius(yb) - 0.005;
    for (const s of [1, -1]) {
      const along = ribPath(i, s)
        .slice(1)
        .map(([x, y, z]) => [x * 0.93, y - 0.008, z * 0.93] as V3);
      out.push({ pts: [[0, yb - 0.006, canalZ], [s * 0.014, yb - 0.008, canalZ + 0.003], ...along], r: 0.0013 });
    }
  }
  return out;
}

/** Spinal cord and the main nerves of the trunk and limbs, with aFlow from the cord outwards. */
export function buildNerves(): BufferGeometry {
  const caudaEquina: Branch = {
    pts: [[0, 1.15, -0.058], [0, 1.1, -0.054], [0, 1.05, -0.05], [0, 1.0, -0.055], [0, 0.97, -0.06]],
    r: 0.0026,
    kids: [
      ...[1, -1].map((s): Branch => ({ pts: onSide(s, [[0.003, 1.148, -0.058], [0.003, 1.08, -0.053], [0.004, 1.0, -0.056], [0.004, 0.965, -0.061]]), r: 0.0012 })),
      ...legNerves(1),
      ...legNerves(-1),
    ],
  };
  const cord: Branch = {
    // the spinal cord runs from the brainstem down the spinal canal to the first lumbar vertebra
    pts: [[0, 1.588, -0.022], [0, 1.56, -0.027], [0, 1.5, -0.029], [0, 1.462, -0.031], [0, 1.44, -0.05], [0, 1.4, -0.064], [0, 1.3, -0.07], [0, 1.2, -0.064], [0, 1.15, -0.058]],
    r: [0.0048, 0.0032],
    kids: [armNerves(1), armNerves(-1), ...intercostalNerves(), caudaEquina],
  };
  return tree([cord], 1);
}

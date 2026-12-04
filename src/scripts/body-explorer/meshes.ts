import { buildBodyMesh, type BodyMeshData } from './sdf';
import { buildBrainMesh, buildSkullMesh } from './head-sdf';

export interface BodyMeshes {
  skin: BodyMeshData;
  skull: BodyMeshData;
  brain: BodyMeshData;
}

/** Builds every SDF-based mesh. `step` is the skin grid size; a larger step means a coarser, faster build. */
export function buildAllMeshes(step: number): BodyMeshes {
  const coarse = step > 0.009;
  return {
    skin: buildBodyMesh(step),
    skull: buildSkullMesh(coarse ? 0.0032 : 0.0028),
    brain: buildBrainMesh(coarse ? 0.0028 : 0.0024),
  };
}

export function meshBuffers(meshes: BodyMeshes): ArrayBuffer[] {
  return Object.values(meshes).flatMap((m: BodyMeshData) => [
    m.positions.buffer as ArrayBuffer,
    m.normals.buffer as ArrayBuffer,
    m.regions.buffer as ArrayBuffer,
    m.indices.buffer as ArrayBuffer,
  ]);
}

/// <reference lib="webworker" />
import { buildAllMeshes, meshBuffers } from './meshes';

self.addEventListener('message', (event: MessageEvent<{ step?: number }>) => {
  const meshes = buildAllMeshes(event.data?.step ?? 0.0085);
  (self as unknown as DedicatedWorkerGlobalScope).postMessage(meshes, meshBuffers(meshes));
});

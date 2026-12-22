/// <reference types="@webgpu/types" />
import { GpuRendererBase } from './GpuRendererBase';
import type { Layer } from '../../../types/document';
import type { PrintAreaDto } from '../../../types/config';

const SHADER = `
struct VSOut { @builtin(position) pos: vec4<f32>, @location(0) uv: vec2<f32> };
@group(0) @binding(0) var samp: sampler;
@group(0) @binding(1) var tex: texture_2d<f32>;
struct Uniforms { res: vec2<f32>, opacity: f32, pad: f32 };
@group(0) @binding(2) var<uniform> u: Uniforms;
@vertex fn vs(@location(0) pos: vec2<f32>, @location(1) uv: vec2<f32>) -> VSOut {
  var o: VSOut; let c = pos / u.res * 2.0 - 1.0; o.pos = vec4<f32>(c.x, -c.y, 0.0, 1.0); o.uv = uv; return o;
}
@fragment fn fs(in: VSOut) -> @location(0) vec4<f32> { return textureSample(tex, samp, in.uv) * u.opacity; }`;

type Gpu = { device: GPUDevice; context: GPUCanvasContext; format: GPUTextureFormat };

const BLEND_STATES: Record<string, GPUBlendState> = {
  normal: { color: { srcFactor: 'one', dstFactor: 'one-minus-src-alpha' }, alpha: { srcFactor: 'one', dstFactor: 'one-minus-src-alpha' } },
  multiply: { color: { srcFactor: 'dst', dstFactor: 'one-minus-src-alpha' }, alpha: { srcFactor: 'one', dstFactor: 'one-minus-src-alpha' } },
  screen: { color: { srcFactor: 'one', dstFactor: 'one-minus-src' }, alpha: { srcFactor: 'one', dstFactor: 'one-minus-src-alpha' } },
  lighten: { color: { srcFactor: 'one', dstFactor: 'one', operation: 'max' }, alpha: { srcFactor: 'one', dstFactor: 'one-minus-src-alpha' } },
  darken: { color: { srcFactor: 'one', dstFactor: 'one', operation: 'min' }, alpha: { srcFactor: 'one', dstFactor: 'one-minus-src-alpha' } },
};

export function webgpuSupports(mode: string): boolean {
  return mode in BLEND_STATES;
}

/**
 * WebGPU compositor with one render pipeline per blend state. The layer
 * tile cache is shared with the WebGL2 path; textures are uploaded with
 * copyExternalImageToTexture and cached per tile key.
 */
export class WebGpuRenderer extends GpuRendererBase {
  readonly backend = 'webgpu' as const;
  private gpu: Gpu | null = null;
  private pipelines = new Map<string, GPURenderPipeline>();
  /** Keyed by the tile canvas itself: a re-rasterised tile (for example once its image loads) is a new canvas and gets a new texture. */
  private textures = new Map<HTMLCanvasElement, GPUTexture>();
  private sampler: GPUSampler | null = null;
  private module: GPUShaderModule | null = null;
  private vertexBuffer: GPUBuffer | null = null;
  private ready = false;

  static available(): boolean {
    return typeof navigator !== 'undefined' && 'gpu' in navigator;
  }

  async init(): Promise<boolean> {
    if (!WebGpuRenderer.available()) return false;
    const adapter = await (navigator as Navigator & { gpu: GPU }).gpu.requestAdapter();
    if (!adapter) return false;
    const device = await adapter.requestDevice();
    const context = this.canvas.getContext('webgpu') as GPUCanvasContext | null;
    if (!context) return false;
    const format = (navigator as Navigator & { gpu: GPU }).gpu.getPreferredCanvasFormat();
    context.configure({ device, format, alphaMode: 'premultiplied' });
    this.gpu = { device, context, format };
    this.module = device.createShaderModule({ code: SHADER });
    this.sampler = device.createSampler({ magFilter: 'linear', minFilter: 'linear', mipmapFilter: 'linear' });
    this.vertexBuffer = device.createBuffer({ size: 4 * 4 * 4 * 4096, usage: GPUBufferUsage.VERTEX | GPUBufferUsage.COPY_DST });
    this.ready = true;
    this.invalidate();
    return true;
  }

  protected onResize(): void {
    if (this.gpu) this.gpu.context.configure({ device: this.gpu.device, format: this.gpu.format, alphaMode: 'premultiplied' });
  }

  private pipeline(mode: string): GPURenderPipeline {
    const key = mode in BLEND_STATES ? mode : 'normal';
    let p = this.pipelines.get(key);
    if (p) return p;
    const { device, format } = this.gpu!;
    p = device.createRenderPipeline({
      layout: 'auto',
      vertex: { module: this.module!, entryPoint: 'vs', buffers: [{ arrayStride: 16, attributes: [{ shaderLocation: 0, offset: 0, format: 'float32x2' }, { shaderLocation: 1, offset: 8, format: 'float32x2' }] }] },
      fragment: { module: this.module!, entryPoint: 'fs', targets: [{ format, blend: BLEND_STATES[key]! }] },
      primitive: { topology: 'triangle-strip' },
    });
    this.pipelines.set(key, p);
    return p;
  }

  private texture(_key: string, source: HTMLCanvasElement): GPUTexture {
    let tex = this.textures.get(source);
    if (tex) return tex;
    const { device } = this.gpu!;
    tex = device.createTexture({ size: [source.width, source.height], format: 'rgba8unorm', usage: GPUTextureUsage.TEXTURE_BINDING | GPUTextureUsage.COPY_DST | GPUTextureUsage.RENDER_ATTACHMENT });
    device.queue.copyExternalImageToTexture({ source }, { texture: tex, premultipliedAlpha: true }, [source.width, source.height]);
    if (this.textures.size > 512) {
      const first = this.textures.keys().next().value;
      if (first) {
        this.textures.get(first)!.destroy();
        this.textures.delete(first);
      }
    }
    this.textures.set(source, tex);
    return tex;
  }

  protected composite(layers: Layer[], area: PrintAreaDto): void {
    if (!this.ready || !this.gpu) return;
    const { device, context } = this.gpu;
    const encoder = device.createCommandEncoder();
    const pass = encoder.beginRenderPass({ colorAttachments: [{ view: context.getCurrentTexture().createView(), clearValue: { r: 0, g: 0, b: 0, a: 0 }, loadOp: 'clear', storeOp: 'store' }] });
    const clip = this.clipRect(area);
    pass.setScissorRect(Math.max(0, Math.floor(clip.x)), Math.max(0, Math.floor(clip.y)), Math.min(this.canvas.width - Math.max(0, Math.floor(clip.x)), Math.ceil(clip.w)), Math.min(this.canvas.height - Math.max(0, Math.floor(clip.y)), Math.ceil(clip.h)));
    const scale = this.viewport.zoom * this.viewport.dpr;
    let offset = 0;
    const flat = this.flatten(layers);
    const all = new Float32Array(flat.length * 16);
    const draws: { tile: string; canvas: HTMLCanvasElement; layer: Layer; offset: number }[] = [];
    for (const layer of flat) {
      const tile = (this.proxy ? this.tiles.liveTile(layer, scale) : this.tiles.tile(layer, scale));
      if (!tile) continue;
      const q = this.quad(layer, tile.pad);
      const uv = [0, 0, 1, 0, 0, 1, 1, 1];
      for (let i = 0; i < 4; i++) {
        all[offset * 4 + i * 4] = q[i * 2]!;
        all[offset * 4 + i * 4 + 1] = q[i * 2 + 1]!;
        all[offset * 4 + i * 4 + 2] = uv[i * 2]!;
        all[offset * 4 + i * 4 + 3] = uv[i * 2 + 1]!;
      }
      draws.push({ tile: tile.key, canvas: tile.canvas, layer, offset });
      offset += 4;
    }
    device.queue.writeBuffer(this.vertexBuffer!, 0, all.buffer, 0, offset * 16);
    for (const draw of draws) {
      const pipeline = this.pipeline(draw.layer.blendMode);
      const uniform = device.createBuffer({ size: 16, usage: GPUBufferUsage.UNIFORM | GPUBufferUsage.COPY_DST });
      device.queue.writeBuffer(uniform, 0, new Float32Array([this.canvas.width, this.canvas.height, draw.layer.opacity, 0]));
      const bind = device.createBindGroup({ layout: pipeline.getBindGroupLayout(0), entries: [{ binding: 0, resource: this.sampler! }, { binding: 1, resource: this.texture(draw.tile, draw.canvas).createView() }, { binding: 2, resource: { buffer: uniform } }] });
      pass.setPipeline(pipeline);
      pass.setBindGroup(0, bind);
      pass.setVertexBuffer(0, this.vertexBuffer!, draw.offset * 16, 64);
      pass.draw(4);
    }
    pass.end();
    device.queue.submit([encoder.finish()]);
  }

  private flatten(layers: Layer[]): Layer[] {
    const out: Layer[] = [];
    for (const layer of layers) {
      if (layer.type === 'group') out.push(...this.flatten(layer.children.filter((c) => c.visible)));
      else if (layer.id !== this.editingId) out.push(layer);
    }
    return out;
  }
}

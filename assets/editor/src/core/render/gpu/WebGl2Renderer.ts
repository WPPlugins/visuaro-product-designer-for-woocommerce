import { GpuRendererBase } from './GpuRendererBase';
import type { Layer } from '../../../types/document';
import type { PrintAreaDto } from '../../../types/config';

const VERT = `#version 300 es
in vec2 a_pos; in vec2 a_uv; uniform vec2 u_res; out vec2 v_uv;
void main(){ v_uv = a_uv; vec2 c = a_pos / u_res * 2.0 - 1.0; gl_Position = vec4(c.x, -c.y, 0.0, 1.0); }`;
const FRAG = `#version 300 es
precision mediump float; in vec2 v_uv; uniform sampler2D u_tex; uniform float u_opacity; out vec4 o;
void main(){ vec4 c = texture(u_tex, v_uv); o = c * u_opacity; }`;

/** Fixed function blend setups for premultiplied alpha sources. Modes not listed fall back to normal. */
const BLENDS: Record<string, [number, number, number]> = {
  normal: [WebGL2RenderingContext.ONE, WebGL2RenderingContext.ONE_MINUS_SRC_ALPHA, WebGL2RenderingContext.FUNC_ADD],
  multiply: [WebGL2RenderingContext.DST_COLOR, WebGL2RenderingContext.ONE_MINUS_SRC_ALPHA, WebGL2RenderingContext.FUNC_ADD],
  screen: [WebGL2RenderingContext.ONE, WebGL2RenderingContext.ONE_MINUS_SRC_COLOR, WebGL2RenderingContext.FUNC_ADD],
  lighten: [WebGL2RenderingContext.ONE, WebGL2RenderingContext.ONE, WebGL2RenderingContext.MAX],
  darken: [WebGL2RenderingContext.ONE, WebGL2RenderingContext.ONE, WebGL2RenderingContext.MIN],
};

export function webgl2Supports(mode: string): boolean {
  return mode in BLENDS;
}

/**
 * Composites cached layer bitmaps as textured quads. Each layer costs one
 * draw call with no re-rasterisation while it moves, so thousands of
 * layers stay smooth. Textures are uploaded once per tile and reused.
 */
export class WebGl2Renderer extends GpuRendererBase {
  readonly backend = 'webgl2' as const;
  private gl: WebGL2RenderingContext;
  private program: WebGLProgram;
  private buffer: WebGLBuffer;
  /** Keyed by the tile canvas itself: a re-rasterised tile (for example once its image loads) is a new canvas and gets a new texture. */
  private textures = new Map<HTMLCanvasElement, WebGLTexture>();
  private uRes: WebGLUniformLocation | null;
  private uOpacity: WebGLUniformLocation | null;

  static available(): boolean {
    try {
      return !!document.createElement('canvas').getContext('webgl2');
    } catch {
      return false;
    }
  }

  constructor(...args: ConstructorParameters<typeof GpuRendererBase>) {
    super(...args);
    const gl = this.canvas.getContext('webgl2', { premultipliedAlpha: true, alpha: true, antialias: true });
    if (!gl) throw new Error('WebGL2 unavailable');
    this.gl = gl;
    this.program = this.link(VERT, FRAG);
    this.buffer = gl.createBuffer()!;
    this.uRes = gl.getUniformLocation(this.program, 'u_res');
    this.uOpacity = gl.getUniformLocation(this.program, 'u_opacity');
    gl.enable(gl.BLEND);
    gl.enable(gl.SCISSOR_TEST);
    gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true);
  }

  private link(vs: string, fs: string): WebGLProgram {
    const gl = this.gl;
    const compile = (type: number, src: string): WebGLShader => {
      const s = gl.createShader(type)!;
      gl.shaderSource(s, src);
      gl.compileShader(s);
      if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(s) ?? 'shader');
      return s;
    };
    const p = gl.createProgram()!;
    gl.attachShader(p, compile(gl.VERTEX_SHADER, vs));
    gl.attachShader(p, compile(gl.FRAGMENT_SHADER, fs));
    gl.linkProgram(p);
    if (!gl.getProgramParameter(p, gl.LINK_STATUS)) throw new Error(gl.getProgramInfoLog(p) ?? 'link');
    return p;
  }

  protected onResize(): void {
    this.gl.viewport(0, 0, this.canvas.width, this.canvas.height);
  }

  private texture(_key: string, source: HTMLCanvasElement): WebGLTexture {
    const gl = this.gl;
    let tex = this.textures.get(source);
    if (tex) return tex;
    tex = gl.createTexture()!;
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, source);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    gl.generateMipmap(gl.TEXTURE_2D);
    if (this.textures.size > 512) {
      const first = this.textures.keys().next().value;
      if (first) {
        gl.deleteTexture(this.textures.get(first)!);
        this.textures.delete(first);
      }
    }
    this.textures.set(source, tex);
    return tex;
  }

  protected composite(layers: Layer[], area: PrintAreaDto): void {
    const gl = this.gl;
    gl.viewport(0, 0, this.canvas.width, this.canvas.height);
    gl.scissor(0, 0, this.canvas.width, this.canvas.height);
    gl.clearColor(0, 0, 0, 0);
    gl.clear(gl.COLOR_BUFFER_BIT);
    const clip = this.clipRect(area);
    gl.scissor(Math.floor(clip.x), Math.floor(this.canvas.height - clip.y - clip.h), Math.ceil(clip.w), Math.ceil(clip.h));
    gl.useProgram(this.program);
    gl.uniform2f(this.uRes, this.canvas.width, this.canvas.height);
    gl.bindBuffer(gl.ARRAY_BUFFER, this.buffer);
    const aPos = gl.getAttribLocation(this.program, 'a_pos');
    const aUv = gl.getAttribLocation(this.program, 'a_uv');
    gl.enableVertexAttribArray(aPos);
    gl.enableVertexAttribArray(aUv);
    gl.vertexAttribPointer(aPos, 2, gl.FLOAT, false, 16, 0);
    gl.vertexAttribPointer(aUv, 2, gl.FLOAT, false, 16, 8);
    const scale = this.viewport.zoom * this.viewport.dpr;
    const data = new Float32Array(16);
    for (const layer of this.flatten(layers)) {
      const tile = (this.proxy ? this.tiles.liveTile(layer, scale) : this.tiles.tile(layer, scale));
      if (!tile) continue;
      const q = this.quad(layer, tile.pad);
      const uv = [0, 0, 1, 0, 0, 1, 1, 1];
      for (let i = 0; i < 4; i++) {
        data[i * 4] = q[i * 2]!;
        data[i * 4 + 1] = q[i * 2 + 1]!;
        data[i * 4 + 2] = uv[i * 2]!;
        data[i * 4 + 3] = uv[i * 2 + 1]!;
      }
      gl.bufferData(gl.ARRAY_BUFFER, data, gl.DYNAMIC_DRAW);
      const [src, dst, eq] = BLENDS[layer.blendMode] ?? BLENDS.normal!;
      gl.blendFunc(src, dst);
      gl.blendEquation(eq);
      gl.bindTexture(gl.TEXTURE_2D, this.texture(tile.key, tile.canvas));
      gl.uniform1f(this.uOpacity, layer.opacity);
      gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
    }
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

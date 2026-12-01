/// <reference types="vite/client" />
interface ImportMetaEnv {
  /** Backend base URL for builds served separately from the API; empty = same origin. */
  readonly VITE_API_BASE_URL?: string;
}

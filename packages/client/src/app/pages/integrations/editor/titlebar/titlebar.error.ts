const httpError =
  /^(?:Client|Server) error: .*? resulted in an? `([^`]+)` response:?\s*([\s\S]*)$/;

const providerMessage = (value: unknown): string | undefined => {
  if (typeof value === "string") {
    return value.trim() || undefined;
  }

  if (value && typeof value === "object") {
    for (const key of ["message", "Message", "error"]) {
      if (key in value) {
        const message = providerMessage(
          (value as Record<string, unknown>)[key],
        );
        if (message) return message;
      }
    }
  }

  return undefined;
};

export const connectionErrorMessage = (error: string): string | undefined => {
  const text = error.trim();
  const response = httpError.exec(text);
  const body = response ? response[2].trim() : text;
  const status = response?.[1];

  if (!body || body.startsWith("<")) {
    return status;
  }

  try {
    return providerMessage(JSON.parse(body)) || status;
  } catch {
    return body.startsWith("{") || body.startsWith("[") ? status : body;
  }
};

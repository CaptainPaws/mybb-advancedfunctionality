use serde::{Deserialize, Deserializer};
use serde_json::{Value, value::RawValue};

use crate::{
    ErrorCode, MAX_JSON_DEPTH, MAX_OPERATION_ID_BYTES, MAX_OPERATION_NAME_BYTES, MAX_REQUEST_BYTES,
    MAX_REQUEST_ID_BYTES, PROTOCOL_VERSION, Response,
};

#[derive(Deserialize)]
struct Correlation {
    request_id: String,
}

#[derive(Deserialize)]
#[serde(deny_unknown_fields)]
struct Envelope<'a> {
    protocol_version: u32,
    request_id: String,
    operation: String,
    #[serde(default, deserialize_with = "present_id")]
    operation_id: Option<String>,
    #[serde(borrow)]
    payload: &'a RawValue,
}

fn present_id<'de, D: Deserializer<'de>>(deserializer: D) -> Result<Option<String>, D::Error> {
    String::deserialize(deserializer).map(Some)
}

pub struct Request<'a> {
    envelope: Envelope<'a>,
}

impl<'a> Request<'a> {
    pub fn operation(&self) -> &str {
        &self.envelope.operation
    }

    pub fn operation_id(&self) -> Option<&str> {
        self.envelope.operation_id.as_deref()
    }

    pub fn payload(&self, max_bytes: usize) -> Result<Payload<'a>, ErrorCode> {
        let payload = self.envelope.payload.get();
        if payload.len() > max_bytes {
            return Err(ErrorCode::InputTooLarge);
        }
        decode_object(payload).ok_or(ErrorCode::InvalidPayload)
    }

    pub fn into_request_id(self) -> String {
        self.envelope.request_id
    }
}

#[derive(Deserialize)]
#[serde(deny_unknown_fields)]
pub struct Payload<'a> {
    pub schema_version: u32,
    #[serde(borrow)]
    input: &'a RawValue,
}

impl Payload<'_> {
    pub fn echo_input(&self) -> Result<EchoInput, ErrorCode> {
        decode_object(self.input.get()).ok_or(ErrorCode::InvalidPayload)
    }
}

#[derive(Deserialize)]
#[serde(deny_unknown_fields)]
pub struct EchoInput {
    pub message: String,
}

fn decode_object<'a, T: Deserialize<'a>>(json: &'a str) -> Option<T> {
    if !json
        .trim_start_matches([' ', '\t', '\n', '\r'])
        .starts_with('{')
    {
        return None;
    }
    serde_json::from_str(json).ok()
}

pub fn decode_request(bytes: &[u8]) -> Result<Request<'_>, Response> {
    if bytes.len() > MAX_REQUEST_BYTES {
        return Err(Response::error(None, ErrorCode::InputTooLarge));
    }
    let json =
        std::str::from_utf8(bytes).map_err(|_| Response::error(None, ErrorCode::InvalidJson))?;
    if !within_depth_limit(json) || serde_json::from_str::<Value>(json).is_err() {
        return Err(Response::error(None, ErrorCode::InvalidJson));
    }

    // Validate correlation independently so other envelope errors can return the client's ID.
    // Deserialize the original JSON at each typed boundary so duplicate fields are visible.
    let is_object = json
        .trim_start_matches([' ', '\t', '\n', '\r'])
        .starts_with('{');
    if !is_object {
        return Err(Response::error(None, ErrorCode::InvalidEnvelope));
    }
    let request_id = serde_json::from_str::<Correlation>(json)
        .ok()
        .map(|correlation| correlation.request_id)
        .filter(|id| valid_id(id, MAX_REQUEST_ID_BYTES))
        .ok_or_else(|| Response::error(None, ErrorCode::InvalidRequestId))?;
    let envelope: Envelope<'_> = serde_json::from_str(json)
        .map_err(|_| Response::error(Some(request_id), ErrorCode::InvalidEnvelope))?;

    let error = if !valid_operation_name(&envelope.operation)
        || envelope
            .operation_id
            .as_deref()
            .is_some_and(|id| !valid_id(id, MAX_OPERATION_ID_BYTES))
    {
        ErrorCode::InvalidEnvelope
    } else if envelope.protocol_version != PROTOCOL_VERSION {
        ErrorCode::UnsupportedProtocolVersion
    } else {
        return Ok(Request { envelope });
    };
    Err(Response::error(Some(envelope.request_id), error))
}

fn valid_id(id: &str, max_bytes: usize) -> bool {
    id.len() <= max_bytes
        && id.as_bytes().first().is_some_and(u8::is_ascii_alphanumeric)
        && id
            .bytes()
            .all(|byte| byte.is_ascii_alphanumeric() || matches!(byte, b'-' | b'_'))
}

fn valid_operation_name(name: &str) -> bool {
    name.len() <= MAX_OPERATION_NAME_BYTES
        && name.split('.').all(|segment| {
            segment
                .as_bytes()
                .first()
                .is_some_and(u8::is_ascii_lowercase)
                && segment
                    .bytes()
                    .all(|byte| byte.is_ascii_lowercase() || byte.is_ascii_digit() || byte == b'_')
        })
}

// Count containers while skipping quoted strings. Serde still validates JSON syntax.
fn within_depth_limit(json: &str) -> bool {
    let mut depth = 0_usize;
    let mut quoted = false;
    let mut escaped = false;
    for byte in json.bytes() {
        if quoted {
            if escaped {
                escaped = false;
            } else if byte == b'\\' {
                escaped = true;
            } else if byte == b'"' {
                quoted = false;
            }
            continue;
        }
        match byte {
            b'"' => quoted = true,
            b'{' | b'[' => {
                depth += 1;
                if depth > MAX_JSON_DEPTH {
                    return false;
                }
            }
            b'}' | b']' => depth = depth.saturating_sub(1),
            _ => {}
        }
    }
    true
}

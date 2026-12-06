//! Application protocol shared by the CLI and future Service adapter.

mod request;

pub use request::{EchoInput, Payload, Request, decode_request};

use serde::Serialize;

pub const PROTOCOL_VERSION: u32 = 1;
pub const PROTOCOL_VERSIONS: [u32; 1] = [PROTOCOL_VERSION];

pub const MAX_REQUEST_BYTES: usize = 16 * 1024;
pub const MAX_RESPONSE_BYTES: usize = 16 * 1024;
pub const MAX_REQUEST_ID_BYTES: usize = 64;
pub const MAX_OPERATION_ID_BYTES: usize = 64;
pub const MAX_OPERATION_NAME_BYTES: usize = 64;
pub const MAX_JSON_DEPTH: usize = 32;

#[derive(Serialize)]
pub struct ProtocolLimits {
    pub max_request_bytes: usize,
    pub max_response_bytes: usize,
    pub max_request_id_bytes: usize,
    pub max_operation_id_bytes: usize,
    pub max_operation_name_bytes: usize,
    pub max_json_depth: usize,
}

pub const PROTOCOL_LIMITS: ProtocolLimits = ProtocolLimits {
    max_request_bytes: MAX_REQUEST_BYTES,
    max_response_bytes: MAX_RESPONSE_BYTES,
    max_request_id_bytes: MAX_REQUEST_ID_BYTES,
    max_operation_id_bytes: MAX_OPERATION_ID_BYTES,
    max_operation_name_bytes: MAX_OPERATION_NAME_BYTES,
    max_json_depth: MAX_JSON_DEPTH,
};

#[derive(Serialize)]
pub struct OperationCapabilities {
    pub name: &'static str,
    pub input_schema_versions: [u32; 1],
    pub output_schema_versions: [u32; 1],
    pub classification: OperationClassification,
    pub requires_operation_id: bool,
    pub limits: OperationLimits,
}

#[derive(Serialize)]
#[serde(rename_all = "snake_case")]
pub enum OperationClassification {
    PureDiagnostic,
}

#[derive(Serialize)]
pub struct OperationLimits {
    pub max_payload_bytes: usize,
    pub max_message_bytes: usize,
}

#[derive(Serialize)]
pub struct EchoResult {
    pub schema_version: u32,
    pub message: String,
    pub intents: [(); 0],
}

#[derive(Serialize)]
#[serde(untagged)]
pub enum OperationResult {
    Echo(EchoResult),
}

#[derive(Clone, Copy, Serialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum ErrorCode {
    InvalidJson,
    InvalidEnvelope,
    UnsupportedProtocolVersion,
    InvalidRequestId,
    UnsupportedOperation,
    UnsupportedDtoVersion,
    InvalidPayload,
    InputTooLarge,
    ResponseTooLarge,
    InternalError,
}

impl ErrorCode {
    fn message(self) -> &'static str {
        match self {
            Self::InvalidJson => "Expected one valid UTF-8 JSON document within the depth limit",
            Self::InvalidEnvelope => "Invalid request envelope",
            Self::UnsupportedProtocolVersion => "Unsupported protocol version",
            Self::InvalidRequestId => "Missing or invalid request ID",
            Self::UnsupportedOperation => "Operation is unavailable",
            Self::UnsupportedDtoVersion => "Unsupported input schema version",
            Self::InvalidPayload => "Invalid operation payload",
            Self::InputTooLarge => "Input exceeds the request or payload size limit",
            Self::ResponseTooLarge => "Response exceeds the size limit",
            Self::InternalError => "Internal engine error",
        }
    }
}

#[derive(Serialize)]
struct ErrorDto {
    code: ErrorCode,
    message: &'static str,
}

#[derive(Serialize)]
#[serde(untagged)]
enum Outcome {
    Success { result: OperationResult, error: () },
    Failure { result: (), error: ErrorDto },
}

#[derive(Serialize)]
pub struct Response {
    protocol_version: u32,
    request_id: Option<String>,
    #[serde(flatten)]
    outcome: Outcome,
}

impl Response {
    pub fn from_result(request_id: String, result: Result<OperationResult, ErrorCode>) -> Self {
        match result {
            Ok(result) => Self {
                protocol_version: PROTOCOL_VERSION,
                request_id: Some(request_id),
                outcome: Outcome::Success { result, error: () },
            },
            Err(code) => Self::error(Some(request_id), code),
        }
    }

    pub fn error(request_id: Option<String>, code: ErrorCode) -> Self {
        Self {
            protocol_version: PROTOCOL_VERSION,
            request_id,
            outcome: Outcome::Failure {
                result: (),
                error: ErrorDto {
                    code,
                    message: code.message(),
                },
            },
        }
    }

    pub fn request_id(&self) -> Option<&str> {
        self.request_id.as_deref()
    }
}

use afe_protocol::{
    EchoResult, ErrorCode, OperationCapabilities, OperationClassification, OperationLimits,
    OperationResult, Payload, Request, Response,
};

struct Operation {
    capabilities: OperationCapabilities,
    handle: fn(&Payload<'_>, &OperationCapabilities) -> Result<OperationResult, ErrorCode>,
}

static REGISTRY: [Operation; 1] = [Operation {
    capabilities: OperationCapabilities {
        name: "diagnostics.echo",
        input_schema_versions: [1],
        output_schema_versions: [1],
        classification: OperationClassification::PureDiagnostic,
        requires_operation_id: false,
        limits: OperationLimits {
            max_payload_bytes: 8 * 1024,
            max_message_bytes: 1024,
        },
    },
    handle: echo,
}];

pub fn operations() -> impl Iterator<Item = &'static OperationCapabilities> {
    REGISTRY.iter().map(|operation| &operation.capabilities)
}

pub fn dispatch(request: Request<'_>) -> Response {
    let result = dispatch_operation(&request);
    Response::from_result(request.into_request_id(), result)
}

fn dispatch_operation(request: &Request<'_>) -> Result<OperationResult, ErrorCode> {
    let operation = REGISTRY
        .iter()
        .find(|operation| operation.capabilities.name == request.operation())
        .ok_or(ErrorCode::UnsupportedOperation)?;
    let capabilities = &operation.capabilities;
    if capabilities.requires_operation_id && request.operation_id().is_none() {
        return Err(ErrorCode::InvalidEnvelope);
    }
    let payload = request.payload(capabilities.limits.max_payload_bytes)?;
    if !capabilities
        .input_schema_versions
        .contains(&payload.schema_version)
    {
        return Err(ErrorCode::UnsupportedDtoVersion);
    }
    (operation.handle)(&payload, capabilities)
}

fn echo(
    payload: &Payload<'_>,
    capabilities: &OperationCapabilities,
) -> Result<OperationResult, ErrorCode> {
    let input = payload.echo_input()?;
    if input.message.len() > capabilities.limits.max_message_bytes {
        return Err(ErrorCode::InvalidPayload);
    }
    Ok(OperationResult::Echo(EchoResult {
        schema_version: capabilities.output_schema_versions[0],
        message: input.message,
        intents: [],
    }))
}

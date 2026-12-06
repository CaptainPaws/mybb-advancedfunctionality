//! Product identity and transport-independent command dispatch.

mod dispatch;

pub use dispatch::{dispatch, operations};

pub const PRODUCT_ID: &str = "afe";
pub const ENGINE_VERSION: &str = env!("CARGO_PKG_VERSION");

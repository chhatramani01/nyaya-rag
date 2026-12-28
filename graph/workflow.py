"""Bounded LangGraph with LangChain tools. Only routing flags cross the pipe."""
import json
from typing import TypedDict
from langchain.tools import tool
from langgraph.graph import END, START, StateGraph


class State(TypedDict, total=False):
    refine: bool
    found: bool
    long: bool
    generate: bool
    verified: bool


def exchange(op: str) -> State:
    print(op, flush=True)
    return json.loads(input())


@tool
def retrieve() -> dict:
    """Retrieve and fuse matching Nepal law passages."""
    return exchange("retrieve")


@tool
def refine() -> dict:
    """Rewrite ambiguous requests and combine a second retrieval pass."""
    return exchange("refine")


@tool
def expand() -> dict:
    """Search the remainder of a long provision for exceptions."""
    return exchange("expand")


@tool
def answer() -> dict:
    """Generate claims and check their quoted evidence."""
    return exchange("answer")


def route(state: State):
    if state["refine"]:
        return "refine"
    if not state["found"]:
        return END
    if state["long"]:
        return "expand"
    return "answer" if state["generate"] else END


def compile_graph():
    graph = StateGraph(State)
    graph.add_node("retrieve", lambda _: retrieve.invoke({}))
    graph.add_node("refine", lambda _: refine.invoke({}))
    graph.add_node("expand", lambda _: expand.invoke({}))
    graph.add_node("answer", lambda _: answer.invoke({}))
    graph.add_edge(START, "retrieve")
    graph.add_conditional_edges("retrieve", route)
    graph.add_conditional_edges("refine", route)
    graph.add_conditional_edges("expand", lambda s: "answer" if s["generate"] else END)
    graph.add_edge("answer", END)
    return graph.compile()


if __name__ == "__main__":
    compile_graph().invoke({"found": False}, {"recursion_limit": 5})
    print("done", flush=True)
